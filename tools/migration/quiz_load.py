"""Draft quiz definitions and archived historical knowledge for synthetic rehearsal."""
from decimal import Decimal, InvalidOperation
import re

import rehearsal as stage


def transform(db, run, table, key, dh, row, add, source_id, insert, Reject):
    def text(value, limit=100000, optional=False):
        if optional and value in (None, ""):
            return None
        if not isinstance(value, str) or not value.strip() or len(value) > limit or "\x00" in value:
            raise Reject("invalid_quiz_text")
        # Do not pass HTML into a native question or exam field in this rehearsal.
        if "<" in value or ">" in value:
            raise Reject("markup_requires_review")
        return value

    def ref(source_table, value, target, optional=False):
        value = source_id(db, source_table, value, target)
        if value is None and not optional:
            raise Reject("missing_quiz_reference")
        return value

    def positive(value, maximum):
        if not re.fullmatch(r"[1-9][0-9]{0,9}", str(value)) or int(value) > maximum:
            raise Reject("invalid_positive_integer")
        return int(value)

    def difficulty(value):
        # Only explicit canonical synthetic values. Numeric legacy level semantics
        # are not guessed, even when a question happens to be usable.
        if value not in ("easy", "medium", "hard"):
            raise Reject("difficulty_mapping_unapproved")
        return value

    def parsed(value):
        try:
            return stage.parse(value)
        except (TypeError, ValueError, RecursionError):
            raise Reject("invalid_quiz_json") from None

    def score(value):
        if value is None:
            return None
        try:
            d = Decimal(str(value))
            if not d.is_finite() or abs(d) >= Decimal("1000000000000") or d != d.quantize(Decimal("0.000001")):
                raise Reject("score_outside_exact_decimal")
            return format(d, "f")
        except InvalidOperation:
            raise Reject("score_outside_exact_decimal") from None

    if table == "eapp_quiz_bank":
        if any(row.get(f) not in (None, "", "0", 0) for f in
               ("question_images", "qvalue_1", "qvalue_2", "qvalue_3", "qvalue_4")):
            raise Reject("media_manifest_required")
        opts = parsed(row.get("q_value"))
        if not isinstance(opts, dict) or set(opts) not in (set("ABCD"), set("1234")):
            raise Reject("explicit_option_keys_required")
        labels = [text(opts[k]) for k in sorted(opts)]
        if len({label.strip().casefold() for label in labels}) != 4:
            raise Reject("duplicate_option_label")
        correct = str(row.get("answers"))
        if correct not in opts:
            raise Reject("unresolved_correct_option")
        category = ref("eapp_quiz_category", row.get("quiz_cid"), "question_categories")
        group = ref("eapp_users_group", row.get("ugid"), "employee_groups", optional=True)
        question = add("questions", {"code": "LEGACY-Q-" + key, "state": "draft"})
        version = add("question_versions", {
            "question_id": question, "revision": 1, "category_id": category,
            "group_id": group, "difficulty": difficulty(row.get("level")),
            "question_type": "single_choice", "prompt": text(row.get("question")),
            "explanation": text(row.get("description"), optional=True), "state": "draft",
        })
        for ordinal, option_key in enumerate(sorted(opts), 1):
            add("question_options", {"question_version_id": version, "ordinal": ordinal,
                "label": opts[option_key], "is_correct": int(option_key == correct)},
                "option:" + option_key)
        return

    if table == "eapp_quiz_exam":
        cycle = ref("eapp_evaluations", row.get("eid"), "evaluation_cycles")
        duration = positive(row.get("quizze_time"), 480) * 60
        groups = []
        raw_groups = row.get("gid")
        if raw_groups not in (None, ""):
            for val in str(raw_groups).split(","):
                gid = ref("eapp_users_group", val.strip(), "employee_groups")
                if gid not in groups:
                    groups.append(gid)
        rules = parsed(row.get("quizze_cate"))
        if not isinstance(rules, list) or not 1 <= len(rules) <= 30:
            raise Reject("invalid_exam_rules")
        normalized = []
        seen = set()
        for item in rules:
            if not isinstance(item, dict) or set(item) != {"chude", "level", "question"}:
                raise Reject("invalid_exam_rule_shape")
            category = ref("eapp_quiz_category", item["chude"], "question_categories")
            level = difficulty(item["level"])
            count = positive(item["question"], 100)
            if (category, level) in seen:
                raise Reject("duplicate_exam_rule")
            seen.add((category, level))
            normalized.append((category, level, count))
        if sum(n for _, _, n in normalized) > 100:
            raise Reject("exam_question_limit")
        # Source wall-clock timezone and end semantics are not approved.
        start, end = row.get("start_day"), row.get("end_day")
        if start and end and str(end) <= str(start):
            raise Reject("invalid_exam_window")
        exam = add("exams", {"cycle_id": cycle, "code": "LEGACY-EXAM-" + key,
                            "name": text(row.get("quizze_name"), 255),
                            "description": text(row.get("description"), optional=True), "state": "draft"})
        version = add("exam_versions", {"exam_id": exam, "cycle_id": cycle, "revision": 1,
                     "duration_seconds": duration, "state": "draft",
                     "policy": stage.canonical({"legacy_rehearsal": True, "policy_approved": False,
                                                "window_unverified": True, "group_policy_unverified": True})})
        for gid in sorted(groups):
            add("exam_version_groups", {"exam_version_id": version, "group_id": gid}, f"group:{gid}")
        for category, level, count in normalized:
            add("exam_rules", {"exam_version_id": version, "category_id": category,
                               "difficulty": level, "question_count": count}, f"rule:{category}:{level}")
        return

    if table not in ("eapp_quiz_result", "eapp_quiz_result_log"):
        raise Reject("unsupported")
    employee = ref("eapp_users", row.get("uid"), "employees")
    cycle = ref("eapp_evaluations", row.get("eid"), "evaluation_cycles")
    version = ref("eapp_evaluations", row.get("eid"), "cycle_versions")
    # Validate referenced group when present, but never infer a single historical
    # participant group from potentially conflicting attempts.
    ref("eapp_users_group", row.get("gid"), "employee_groups", optional=True)
    raw, percentage = score(row.get("score")), score(row.get("percentage"))
    participant = db.execute(
        "SELECT id FROM evaluation_participants WHERE cycle_id=? AND employee_id=?",
        (cycle, employee)).fetchone()
    if participant is None:
        pid = add("evaluation_participants", {
            "cycle_id": cycle, "cycle_version_id": version, "employee_id": employee,
            "group_id": None, "eligibility_state": "unknown",
            "scope_snapshot": stage.canonical({"legacy_evidence": True, "scope_unverified": True}),
        }, "participant")
    else:
        pid = participant[0]
        # Multiple source records can legitimately point to the same participant.
        from native_load import SOURCE
        insert(db, "legacy_id_maps", {
            "source_system": SOURCE, "source_table": table, "source_key": key,
            "target_table": "evaluation_participants", "target_slot": "participant",
            "target_id": pid, "source_digest": dh, "run_id": run,
        })
    attempt_no = db.execute(
        "SELECT coalesce(max(attempt_no),0)+1 FROM exam_attempts WHERE participant_id=?",
        (pid,)).fetchone()[0]
    attempt = add("exam_attempts", {
        "participant_id": pid, "cycle_id": cycle, "exam_version_id": None,
        "attempt_no": attempt_no, "state": "legacy_archived", "origin": "legacy",
        "lock_version": 1, "legacy_resolution": "chronology_and_snapshot_unverified",
    })
    result = add("knowledge_results", {
        "attempt_id": attempt, "raw_score": raw, "percentage": percentage,
        "origin": "legacy", "quality": "legacy_unverified",
    })
    # SQLite NUMERIC affinity may round; reject rather than accept a lossy value.
    stored = db.execute("SELECT raw_score,percentage FROM knowledge_results WHERE id=?",
                        (result,)).fetchone()
    for original, actual in zip((raw, percentage), stored):
        if (original is None) != (actual is None) or (
                original is not None and Decimal(original) != Decimal(str(actual))):
            raise Reject("sqlite_score_precision_loss")
    # No historical max_points or timestamps are invented. Keep the complete
    # synthetic source row in the companion staging ledger, addressable by digest.
    add("legacy_archives", {
        "run_id": run, "source_table": table, "source_key": key, "source_digest": dh,
        "protected_ref": "synthetic-ledger:" + dh, "reason_code": "snapshot_evidence_required",
        "state": "review_required",
    })


def verify(db, Reject):
    checks = (
        "SELECT count(*) FROM questions WHERE state!='draft'",
        "SELECT count(*) FROM question_versions WHERE state!='draft' OR published_at IS NOT NULL",
        "SELECT count(*) FROM exams WHERE state!='draft'",
        "SELECT count(*) FROM exam_versions WHERE state!='draft' OR published_at IS NOT NULL OR opens_at IS NOT NULL OR closes_at IS NOT NULL",
        "SELECT count(*) FROM evaluation_participants WHERE eligibility_state!='unknown' OR group_id IS NOT NULL",
        "SELECT count(*) FROM exam_attempts WHERE state!='legacy_archived' OR origin!='legacy' OR exam_version_id IS NOT NULL OR started_at IS NOT NULL OR deadline_at IS NOT NULL OR finalized_at IS NOT NULL OR last_saved_at IS NOT NULL",
        "SELECT count(*) FROM knowledge_results WHERE origin!='legacy' OR grading_version IS NOT NULL OR max_score IS NOT NULL OR correct_count IS NOT NULL OR question_count IS NOT NULL",
        "SELECT count(*) FROM question_versions v WHERE (SELECT count(*) FROM question_options o WHERE o.question_version_id=v.id)!=4 OR (SELECT coalesce(sum(is_correct),0) FROM question_options o WHERE o.question_version_id=v.id)!=1",
    )
    if any(db.execute(sql).fetchone()[0] for sql in checks):
        raise Reject("unsafe_quiz_rehearsal_state")
    counts = [db.execute("SELECT count(*) FROM " + t).fetchone()[0]
              for t in ("exam_attempts", "knowledge_results")]
    counts.append(db.execute("SELECT count(*) FROM legacy_archives WHERE source_table IN "
                             "('eapp_quiz_result','eapp_quiz_result_log')").fetchone()[0])
    if len(set(counts)) != 1:
        raise Reject("historical_count_mismatch")
