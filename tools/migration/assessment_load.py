"""Synthetic-only attitude/performance adapter. Never approves or recalculates scores."""
from decimal import Decimal, InvalidOperation
import re

import rehearsal as stage

TABLES = ("eapp_attitude_criterias", "eapp_attitude_results", "eapp_sale_performances")


def transform(db, source, run, table, key, dh, row, add, source_id, insert, Reject):
    from native_load import SOURCE

    def alias(target, target_id, slot):
        insert(db, "legacy_id_maps", {
            "source_system": SOURCE, "source_table": table, "source_key": key,
            "target_table": target, "target_slot": slot, "target_id": target_id,
            "source_digest": dh, "run_id": run,
        })
        return target_id

    def ref(source_table, value, target):
        mapped = source_id(db, source_table, value, target)
        if mapped is None:
            raise Reject("missing_assessment_reference")
        return mapped

    def text(value, limit, optional=False):
        if optional and value in (None, ""):
            return None
        if (not isinstance(value, str) or not value.strip() or len(value) > limit
                or "\x00" in value or "<" in value or ">" in value):
            raise Reject("invalid_assessment_text")
        return value

    def decimal(value, optional=False):
        if optional and value is None:
            return None
        if not re.fullmatch(r"[+-]?[0-9]+(?:\.[0-9]+)?", str(value)):
            raise Reject("invalid_assessment_score")
        try:
            d = Decimal(str(value))
            if abs(d) >= Decimal("1000000000000") or d != d.quantize(Decimal("0.000001")):
                raise Reject("assessment_score_precision")
            return format(d, "f")
        except InvalidOperation:
            raise Reject("assessment_score_precision") from None

    def exact(target, field, target_id, original):
        # SQL identifiers are internal literals only.
        actual = db.execute(f"SELECT {field} FROM {target} WHERE id=?", (target_id,)).fetchone()[0]
        if ((actual is None) != (original is None)
                or (original is not None and Decimal(str(actual)) != Decimal(original))):
            raise Reject("sqlite_assessment_precision_loss")

    def parse(value):
        try:
            return stage.parse(value)
        except (ValueError, TypeError, RecursionError):
            raise Reject("assessment_json_unresolved") from None

    def archive(reason):
        add("legacy_archives", {
            "run_id": run, "source_table": table, "source_key": key,
            "source_digest": dh, "protected_ref": "synthetic-ledger:" + dh,
            "reason_code": reason, "state": "review_required",
        })

    if table == "eapp_attitude_criterias":
        prompt = text(row.get("question"), 16000)
        scale = parse(row.get("q_value"))
        # Only explicit labelled integer levels; never translate undocumented
        # legacy codes, derive weights, or assert an old template was in use.
        if not isinstance(scale, list) or not 2 <= len(scale) <= 10:
            raise Reject("assessment_scale_shape")
        values = set()
        normalized = []
        for item in scale:
            if not isinstance(item, dict) or set(item) != {"value", "label"}:
                raise Reject("assessment_scale_shape")
            raw = item["value"]
            if not re.fullmatch(r"[0-9]{1,4}", str(raw)) or int(raw) > 1000:
                raise Reject("assessment_scale_value")
            val = int(raw)
            if val in values:
                raise Reject("duplicate_assessment_scale_value")
            values.add(val)
            normalized.append({"value": val, "label": text(item["label"], 255)})
        if max(values) <= 0:
            raise Reject("assessment_scale_value")
        current = db.execute("SELECT id FROM assessment_templates WHERE code='LEGACY-ATTITUDE-OBSERVED'").fetchone()
        if current is None:
            template = add("assessment_templates", {
                "code": "LEGACY-ATTITUDE-OBSERVED", "name": "Synthetic observed legacy criteria",
                "state": "draft",
            }, "observed-template")
            version = add("assessment_template_versions", {
                "template_id": template, "revision": 1, "state": "draft",
            }, "observed-version")
        else:
            template = alias("assessment_templates", current[0], "observed-template")
            version = db.execute("SELECT id FROM assessment_template_versions WHERE template_id=? AND revision=1",
                                 (template,)).fetchone()[0]
            alias("assessment_template_versions", version, "observed-version")
        ordinal = db.execute("SELECT coalesce(max(ordinal),0)+1 FROM assessment_criteria WHERE template_version_id=?",
                             (version,)).fetchone()[0]
        if ordinal > 50:
            raise Reject("assessment_criteria_limit")
        add("assessment_criteria", {
            "template_version_id": version, "ordinal": ordinal, "prompt": prompt,
            "scale": stage.canonical(normalized), "weight": None, "max_points": None,
        })
        archive("criteria_order_and_policy_unverified")
        return

    if table == "eapp_attitude_results":
        employee = ref("eapp_users", row.get("uid"), "employees")
        cycle_key = row.get("eval_id")
        original = decimal(row.get("score"), optional=True)
    elif table == "eapp_sale_performances":
        # Match the exact source code, not a normalized target code or a latest
        # cycle. A candidate must also have an actual employee crosswalk.
        code = row.get("code")
        if not isinstance(code, str) or not code.strip():
            raise Reject("missing_performance_employee_code")
        matches = source.execute(
            "SELECT source_key FROM staged WHERE source_table='eapp_users' AND "
            "json_extract(payload,'$.code') COLLATE BINARY=?",
            (code,)).fetchall()
        if len(matches) != 1:
            raise Reject("ambiguous_or_missing_performance_employee")
        employee = ref("eapp_users", matches[0][0], "employees")
        cycle_key = row.get("eid")
        original = decimal(row.get("score"))
    else:
        raise Reject("unsupported_assessment_source")

    cycle = ref("eapp_evaluations", cycle_key, "evaluation_cycles")
    version = ref("eapp_evaluations", cycle_key, "cycle_versions")
    current = db.execute("SELECT id FROM evaluation_participants WHERE cycle_id=? AND employee_id=?",
                         (cycle, employee)).fetchone()
    if current is None:
        participant = add("evaluation_participants", {
            "cycle_id": cycle, "cycle_version_id": version, "employee_id": employee,
            "group_id": None, "eligibility_state": "unknown",
            "scope_snapshot": stage.canonical({"legacy_evidence": True, "scope_unverified": True}),
        }, "participant")
    else:
        participant = alias("evaluation_participants", current[0], "participant")

    if table == "eapp_attitude_results":
        revision = db.execute("SELECT coalesce(max(revision),0)+1 FROM assessments WHERE participant_id=?",
                              (participant,)).fetchone()[0]
        assessment = add("assessments", {
            "participant_id": participant, "revision": revision, "state": "legacy_archived",
            "score": original, "origin": "legacy", "lock_version": 1,
        })
        exact("assessments", "score", assessment, original)
        # Native historical answers are safe only for an explicit ordered snapshot
        # with a prompt and actual points. Never attach the observed current template.
        # Unknown shapes stay in the staging ledger without partial reconstruction.
        raw = row.get("a_value")
        answer_rows = []
        reason = "assessment_snapshot_unresolved"
        if raw not in (None, ""):
            try:
                items = parse(raw)
                if not isinstance(items, list) or not 1 <= len(items) <= 50:
                    raise Reject("assessment_snapshot_shape")
                for item in items:
                    if (not isinstance(item, dict) or not {"prompt", "points"} <= set(item)
                            or not set(item) <= {"prompt", "points", "comment"}):
                        raise Reject("assessment_snapshot_shape")
                    answer_rows.append({
                        "prompt_snapshot": text(item["prompt"], 16000),
                        "points": decimal(item["points"], optional=True),
                        "comment": text(item.get("comment"), 16000, optional=True),
                    })
                reason = "assessment_actor_and_chronology_unverified"
            except Reject:
                answer_rows = []
        if answer_rows:
            # A lossy SQLite value rejects the entire source row atomically.
            for ordinal, answer in enumerate(answer_rows, 1):
                aid = add("assessment_answers", {
                    **answer, "assessment_id": assessment, "ordinal": ordinal,
                    "template_version_id": None, "criterion_id": None,
                }, f"answer:{ordinal}")
                exact("assessment_answers", "points", aid, answer["points"])
        archive(reason)
    else:
        revision = db.execute("SELECT coalesce(max(revision),0)+1 FROM performance_results WHERE participant_id=?",
                              (participant,)).fetchone()[0]
        result = add("performance_results", {
            "participant_id": participant, "revision": revision, "state": "legacy_archived",
            "score": original, "source_kind": "legacy",
        })
        exact("performance_results", "score", result, original)
        archive("performance_actor_and_chronology_unverified")


def verify(db, Reject):
    checks = (
        "SELECT count(*) FROM assessment_templates WHERE state!='draft'",
        "SELECT count(*) FROM assessment_template_versions WHERE state!='draft' OR published_at IS NOT NULL",
        "SELECT count(*) FROM assessment_criteria WHERE weight IS NOT NULL OR max_points IS NOT NULL",
        "SELECT count(*) FROM assessments WHERE state!='legacy_archived' OR origin!='legacy' OR "
        "template_version_id IS NOT NULL OR reviewer_id IS NOT NULL OR submitted_at IS NOT NULL OR decided_at IS NOT NULL",
        "SELECT count(*) FROM assessment_answers WHERE template_version_id IS NOT NULL OR criterion_id IS NOT NULL",
        "SELECT count(*) FROM performance_results WHERE state!='legacy_archived' OR source_kind!='legacy' "
        "OR recorded_by IS NOT NULL OR recorded_at IS NOT NULL",
    )
    if any(db.execute(sql).fetchone()[0] for sql in checks):
        raise Reject("unsafe_assessment_rehearsal_state")
    for table, target in zip(TABLES, ("assessment_criteria", "assessments", "performance_results")):
        n = db.execute("SELECT count(*) FROM legacy_archives WHERE source_table=? AND state='review_required'",
                       (table,)).fetchone()[0]
        if n != db.execute(f"SELECT count(*) FROM {target}").fetchone()[0]:
            raise Reject("assessment_archive_count_mismatch")
