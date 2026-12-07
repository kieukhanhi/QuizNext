"""Passport/support synthetic rehearsal; archive-only history, no automatic publication."""
import datetime

import rehearsal as stage

TABLES = ("eapp_passport_quizz", "eapp_passport_result", "eapp_passport_feedback",
          "eapp_users_feedback", "eapp_help", "eapp_article")


def transform(db, source, run, table, key, dh, row, add, source_id, insert, Reject):
    from native_load import SOURCE

    def alias(target, target_id, slot):
        insert(db, "legacy_id_maps", {
            "source_system": SOURCE, "source_table": table, "source_key": key,
            "target_table": target, "target_slot": slot, "target_id": target_id,
            "source_digest": dh, "run_id": run,
        })
        return target_id

    def ref(source_table, raw, target, optional=False):
        target_id = source_id(db, source_table, raw, target)
        if target_id is None and not optional:
            raise Reject("missing_passport_reference")
        return target_id

    def text(value, limit, optional=False):
        if optional and value in (None, ""):
            return None
        if (not isinstance(value, str) or not value.strip() or len(value) > limit
                or "\x00" in value or "<" in value or ">" in value):
            raise Reject("passport_plain_text_required")
        return value

    def groups(raw, scalar=False):
        if raw in (None, ""):
            return []
        try:
            items = [raw] if scalar and stage.key_of(raw) else stage.parse(raw)
        except (ValueError, TypeError, RecursionError):
            raise Reject("invalid_passport_group_list") from None
        if not isinstance(items, list) or len(items) > 100 or any(not stage.key_of(x) for x in items):
            raise Reject("invalid_passport_group_list")
        return sorted({ref("eapp_users_group", val, "employee_groups") for val in items})

    def archive(reason):
        add("legacy_archives", {
            "run_id": run, "source_table": table, "source_key": key,
            "source_digest": dh, "protected_ref": "synthetic-ledger:" + dh,
            "reason_code": reason, "state": "review_required",
        })

    if table == "eapp_article":
        # No PK in source schema: key already consists of digest + row ordinal.
        archive("article_publication_and_mapping_unapproved")
        return

    if table == "eapp_passport_quizz":
        name = text(row.get("name"), 255)
        group_ids = groups(row.get("gid"))
        # No assignment is made to a pending migrated user; admin ID and
        # feedback flag remain provenance until policy and scope are approved.
        task = add("passport_tasks", {"code": "LEGACY-HS-" + key, "name": name, "state": "draft"})
        version = add("passport_task_versions", {
            "task_id": task, "revision": 1, "name": name,
            "description": text(row.get("description"), 20000, True),
            "note": text(row.get("note"), 16000, True), "state": "draft",
        }, "observed-version")
        for gid in group_ids:
            add("passport_task_groups", {"task_version_id": version, "group_id": gid}, f"group:{gid}")
        archive("task_assignment_and_feedback_policy_unverified")
        return

    if table == "eapp_passport_result":
        emp = ref("eapp_users", row.get("uid"), "employees")
        task = ref("eapp_passport_quizz", row.get("pid"), "passport_tasks")
        year, period = str(row.get("year")), str(row.get("time"))
        if not (len(year) == 4 and year.isascii() and year.isdigit()
                and 1900 <= int(year) <= 9999 and period in ("1", "2")):
            raise Reject("invalid_passport_period")
        year, period = int(year), int(period)
        name = text(row.get("taskname"), 255)
        completed = row.get("datecomplete")
        if completed not in (None, ""):
            try:
                completed = datetime.date.fromisoformat(completed).isoformat()
            except (TypeError, ValueError):
                raise Reject("invalid_passport_completion_date") from None
        else:
            completed = None
        comment = text(row.get("comment"), 20000, True)
        prior = db.execute("SELECT id FROM passport_periods WHERE year=? AND period_no=?",
                           (year, period)).fetchone()
        if prior is None:
            pid = add("passport_periods", {
                "year": year, "period_no": period, "name": f"Legacy H&S {year}/{period}",
                "state": "archived",
            }, "period")
        else:
            pid = alias("passport_periods", prior[0], "period")
        # A historical snapshot is separate from the observed current definition,
        # even when its name is identical. Reuse a name-only snapshot within
        # this task, not a claim of the exact historical version.
        snapshot = db.execute("SELECT id FROM passport_task_versions WHERE task_id=? "
                              "AND name COLLATE BINARY=? AND state='retired'", (task, name)).fetchone()
        if snapshot is None:
            revision = db.execute("SELECT coalesce(max(revision),0)+1 FROM passport_task_versions WHERE task_id=?",
                                  (task,)).fetchone()[0]
            version = add("passport_task_versions", {
                "task_id": task, "revision": revision, "name": name, "state": "retired",
            }, "historical-name-snapshot")
        else:
            version = alias("passport_task_versions", snapshot[0], "historical-name-snapshot")
        prior = db.execute("SELECT id FROM passport_period_tasks WHERE period_id=? AND task_version_id=?",
                           (pid, version)).fetchone()
        if prior is None:
            period_task = add("passport_period_tasks", {"period_id": pid, "task_version_id": version}, "period-task")
        else:
            period_task = alias("passport_period_tasks", prior[0], "period-task")
        revision = db.execute("SELECT coalesce(max(revision),0)+1 FROM passport_submissions "
                              "WHERE employee_id=? AND period_task_id=?", (emp, period_task)).fetchone()[0]
        add("passport_submissions", {
            "employee_id": emp, "period_task_id": period_task, "revision": revision,
            "task_name": name, "comment": comment, "completed_on": completed,
            "state": "legacy_archived", "origin": "legacy",
        })
        archive("passport_history_version_and_status_unverified")
        return

    if table == "eapp_passport_feedback":
        emp = ref("eapp_users", row.get("uid"), "employees")
        sub = ref("eapp_passport_result", row.get("rid"), "passport_submissions")
        owner = db.execute("SELECT employee_id FROM passport_submissions WHERE id=?", (sub,)).fetchone()
        if owner is None or owner[0] != emp:
            raise Reject("passport_native_owner_mismatch")
        author = ref("eapp_users", row.get("admin_id"), "users", True)
        add("passport_feedback", {
            "submission_id": sub, "author_id": author,
            "body": text(row.get("feedback"), 16000),
        })
        archive("feedback_timestamp_and_author_role_unverified")
        return

    if table == "eapp_users_feedback":
        raw_code = row.get("code")
        matches = source.execute("SELECT source_key FROM staged WHERE source_table='eapp_users' "
                                 "AND json_extract(payload,'$.code') COLLATE BINARY=?",
                                 (raw_code,)).fetchall() if isinstance(raw_code, str) and raw_code.strip() else []
        employee = None
        if len(matches) == 1:
            try:
                employee = ref("eapp_users", matches[0][0], "employees")
            except Reject:
                pass
        group = ref("eapp_users_group", row.get("gid"), "employee_groups", True)
        # Do not duplicate contact information into the app. The original
        # synthetic sender details remain in the companion private ledger.
        add("support_feedback", {
            "employee_id": employee, "group_id": group,
            "sender_snapshot": stage.canonical({"legacy_digest": dh, "identity_verified": False}),
            "body": text(row.get("note"), 16000), "state": "legacy_archived",
        })
        archive("support_sender_status_and_timestamp_unverified")
        return

    if table == "eapp_help":
        # Unverified video URLs/paths and markup remain in staging, not copied
        # into a native article. Plain-text-only, no fetching remote content.
        if row.get("video") not in (None, "", "0", 0):
            raise Reject("help_media_manifest_required")
        group_ids = groups(row.get("gid"), scalar=True)
        article = add("help_articles", {
            "title": text(row.get("title"), 255), "body": text(row.get("note"), 20000, True),
            "state": "draft",
        })
        for gid in group_ids:
            add("help_article_groups", {"article_id": article, "group_id": gid}, f"group:{gid}")
        archive("help_publication_and_timestamp_unverified")
        return

    raise Reject("unsupported_passport_source")


def verify(db, Reject):
    checks = (
        "SELECT count(*) FROM passport_periods WHERE state!='archived' OR completion_policy IS NOT NULL OR starts_at IS NOT NULL OR ends_at IS NOT NULL",
        "SELECT count(*) FROM passport_tasks WHERE state!='draft'",
        "SELECT count(*) FROM passport_task_versions WHERE state NOT IN ('draft','retired') OR assigned_admin_id IS NOT NULL OR feedback_required IS NOT NULL",
        "SELECT count(*) FROM passport_period_tasks p JOIN passport_task_versions v ON v.id=p.task_version_id WHERE v.state!='retired'",
        "SELECT count(*) FROM passport_submissions WHERE state!='legacy_archived' OR origin!='legacy' OR submitted_at IS NOT NULL",
        "SELECT count(*) FROM passport_feedback WHERE posted_at IS NOT NULL",
        "SELECT count(*) FROM support_feedback WHERE state!='legacy_archived' OR submitted_at IS NOT NULL",
        "SELECT count(*) FROM help_articles WHERE state!='draft' OR published_at IS NOT NULL OR video_file_id IS NOT NULL",
    )
    if any(db.execute(sql).fetchone()[0] for sql in checks):
        raise Reject("unsafe_passport_rehearsal_state")
    for table, target in zip(TABLES[:-1], ("passport_tasks", "passport_submissions", "passport_feedback",
                                         "support_feedback", "help_articles")):
        n = db.execute("SELECT count(*) FROM legacy_archives WHERE source_table=? AND state='review_required'",
                       (table,)).fetchone()[0]
        if n != db.execute(f"SELECT count(*) FROM {target}").fetchone()[0]:
            raise Reject("passport_archive_count_mismatch")
    if db.execute("SELECT count(*) FROM legacy_archives WHERE source_table='eapp_article' "
                  "AND state!='review_required'").fetchone()[0]:
        raise Reject("article_archive_state")
