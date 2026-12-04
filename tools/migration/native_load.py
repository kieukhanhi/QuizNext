"""Synthetic-only native master data rehearsal on a fresh Laravel SQLite file."""
import argparse
import collections
import json
import os
from pathlib import Path
import re
import sqlite3
import subprocess
import sys
import tempfile
from contextlib import closing

import rehearsal as stage

VERSION = "phase14-native-passport-v4"
SOURCE = "quiz-legacy-synthetic"
# Fixed test-only timestamp to make two rehearsals byte-value comparable.
STAMP = "2026-01-01 00:00:00"
TABLES = ("eapp_users_group", "eapp_users", "eapp_evaluations", "eapp_quiz_category",
          "eapp_quiz_bank", "eapp_quiz_exam", "eapp_quiz_result", "eapp_quiz_result_log",
          "eapp_attitude_criterias", "eapp_attitude_results", "eapp_sale_performances",
          "eapp_passport_quizz", "eapp_passport_result", "eapp_passport_feedback",
          "eapp_users_feedback", "eapp_help", "eapp_article")
TARGETS = ("employee_groups", "employees", "users", "evaluation_cycles",
           "cycle_versions", "question_categories", "questions", "question_versions",
           "question_options", "exams", "exam_versions", "exam_version_groups", "exam_rules",
           "evaluation_participants", "exam_attempts", "knowledge_results", "legacy_archives",
           "assessment_templates", "assessment_template_versions", "assessment_criteria",
           "assessments", "assessment_answers", "performance_results",
           "passport_periods", "passport_tasks", "passport_task_versions", "passport_period_tasks",
           "passport_task_groups", "passport_submissions", "passport_feedback",
           "support_feedback", "help_articles", "help_article_groups")
EMPTY = ("user_role_grants", "outbox_events", "audit_logs", "notifications", "notification_deliveries")
NOLOAD = ("passport_submission_files", "retake_grants",
          "attempt_questions", "attempt_options", "attempt_answers", "stored_files")


class Rejected(ValueError):
    pass


def required_text(value, limit):
    if not isinstance(value, str) or not value.strip() or len(value) > limit or "\x00" in value:
        raise Rejected("invalid_text")
    return value.strip()


def code(value):
    value = required_text(value, 100).upper()
    if not re.fullmatch(r"[A-Z0-9._-]{1,100}", value):
        raise Rejected("invalid_code")
    return value


def optional_date(value):
    if value in (None, ""):
        return None
    import datetime
    try:
        return datetime.date.fromisoformat(value).isoformat()
    except (TypeError, ValueError):
        raise Rejected("invalid_date") from None


def insert(db, table, fields):
    # Table and columns are hardcoded by the importer; source values are bound.
    data = {**fields, "created_at": STAMP, "updated_at": STAMP}
    names = ",".join(data)
    params = ",".join("?" for _ in data)
    return db.execute(f"INSERT INTO {table} ({names}) VALUES ({params})", tuple(data.values())).lastrowid


def link(db, run, table, key, dh, target, slot, fields):
    target_id = insert(db, target, fields)
    insert(db, "legacy_id_maps", {
        "source_system": SOURCE, "source_table": table, "source_key": key,
        "target_table": target, "target_slot": slot, "target_id": target_id,
        "source_digest": dh, "run_id": run,
    })
    return target_id


def source_id(db, table, value, target):
    if value in (None, "", 0, "0"):
        return None
    key = stage.key_of(value)
    match = db.execute(
        "SELECT target_id FROM legacy_id_maps WHERE source_system=? AND source_table=? AND source_key=? AND target_table=?",
        (SOURCE, table, key, target)).fetchall()
    if len(match) != 1:
        raise Rejected("unresolved_native_reference")
    return match[0][0]


def transform(db, source, run, table, key, dh, row):
    def add(target, fields, slot="primary"):
        return link(db, run, table, key, dh, target, slot, fields)

    if table == "eapp_users_group":
        level = row.get("level")
        if level in (None, ""):
            level = None
        elif re.fullmatch(r"[0-9]{1,9}", str(level)):
            level = int(level)
        else:
            raise Rejected("invalid_level")
        add("employee_groups", {"code": code(row.get("code")),
                                "name": required_text(row.get("group_name"), 255),
                                "level": level, "state": "inactive"})
    elif table == "eapp_users":
        employee_code = code(row.get("code"))
        starts, ends = optional_date(row.get("starting_day")), optional_date(row.get("stopping_day"))
        if starts and ends and ends < starts:
            raise Rejected("invalid_date_order")
        group = source_id(db, "eapp_users_group", row.get("gid"), "employee_groups")
        emp = add("employees", {"code": employee_code,
                                "full_name": required_text(row.get("name"), 255),
                                "group_id": group, "employment_status": "inactive",
                                "started_on": starts, "ended_on": ends})
        add("users", {"employee_id": emp, "login": employee_code.lower(),
                      "password": None, "email": None, "state": "pending",
                      "password_reset_required": 1, "auth_version": 1})
    elif table == "eapp_evaluations":
        cycle = add("evaluation_cycles", {"code": "LEGACY-EVAL-" + key,
                                          "name": required_text(row.get("evaluation_name"), 255),
                                          "state": "draft"})
        add("cycle_versions", {"cycle_id": cycle, "revision": 1, "state": "draft",
                               "config": stage.canonical({"legacy_rehearsal": True,
                                                         "policy_approved": False})})
    elif table == "eapp_quiz_category":
        add("question_categories", {"code": "LEGACY-CAT-" + key,
                                    "name": required_text(row.get("category_name"), 255),
                                    "state": "inactive"})
    elif table in ("eapp_attitude_criterias", "eapp_attitude_results", "eapp_sale_performances"):
        import assessment_load
        assessment_load.transform(db, source, run, table, key, dh, row, add, source_id, insert, Rejected)
    elif table in ("eapp_passport_quizz", "eapp_passport_result", "eapp_passport_feedback",
                   "eapp_users_feedback", "eapp_help", "eapp_article"):
        import passport_load
        passport_load.transform(db, source, run, table, key, dh, row, add, source_id, insert, Rejected)
    else:
        import quiz_load
        quiz_load.transform(db, run, table, key, dh, row, add, source_id, insert, Rejected)


def load(db, source):
    report = stage.reconcile(source)
    counts = {}
    reasons = collections.Counter()
    # One fresh target only. No updates to existing operational rows.
    for table in TARGETS + ("migration_runs", "legacy_id_maps"):
        if db.execute(f"SELECT count(*) FROM {table}").fetchone()[0]:
            raise Rejected("target_not_empty")
    with db:
        run = insert(db, "migration_runs", {"source_system": SOURCE,
                     "snapshot_digest": report["snapshot_digest"], "mapping_version": VERSION,
                     "state": "rehearsal_partial", "started_at": STAMP, "finished_at": STAMP})
        for table in TABLES:
            counts[table] = {"loaded": 0, "rejected": 0, "not_candidate": 0}
            rows = source.execute("SELECT source_key,source_digest,payload,disposition FROM staged "
                                  "WHERE source_table=? ORDER BY length(source_key),source_key,ordinal", (table,))
            for key, dh, payload, disposition in rows:
                if disposition != "candidate" and not (table == "eapp_article" and disposition == "archived"):
                    counts[table]["not_candidate"] += 1
                    continue
                db.execute("SAVEPOINT source_row")
                try:
                    transform(db, source, run, table, key, dh, json.loads(payload))
                    db.execute("RELEASE source_row")
                    counts[table]["loaded"] += 1
                except (Rejected, sqlite3.IntegrityError) as exc:
                    db.execute("ROLLBACK TO source_row")
                    db.execute("RELEASE source_row")
                    counts[table]["rejected"] += 1
                    reasons[str(exc) if isinstance(exc, Rejected) else "constraint_violation"] += 1
        summary = {"tables": counts, "reasons": dict(reasons),
                   "unimplemented_source_tables": sorted(set(stage.MAP) - set(TABLES)),
                   "source_ledger_digest": report["ledger_digest"],
                   "release_ready": False}
        db.execute("UPDATE migration_runs SET stats=? WHERE id=?", (stage.canonical(summary), run))
        verify(db)
    return verify(db)


def verify(db):
    if db.execute("PRAGMA integrity_check").fetchall() != [("ok",)]:
        raise Rejected("integrity")
    if db.execute("PRAGMA foreign_key_check").fetchall():
        raise Rejected("foreign_keys")
    run = db.execute("SELECT id,stats FROM migration_runs WHERE source_system=? AND mapping_version=?",
                     (SOURCE, VERSION)).fetchall()
    if len(run) != 1:
        raise Rejected("manifest")
    result = json.loads(run[0][1])
    if db.execute("SELECT count(*) FROM users WHERE state!='pending' OR password IS NOT NULL "
                  "OR password_reset_required!=1 OR email IS NOT NULL").fetchone()[0]:
        raise Rejected("active_or_credentialed_user")
    for table in EMPTY + NOLOAD:
        if db.execute(f"SELECT count(*) FROM {table}").fetchone()[0]:
            raise Rejected("unexpected_side_effect")
    import quiz_load
    quiz_load.verify(db, Rejected)
    import assessment_load
    assessment_load.verify(db, Rejected)
    import passport_load
    passport_load.verify(db, Rejected)
    digest_rows = {}
    total = 0
    for table in TARGETS:
        rows = db.execute(f"SELECT * FROM {table} ORDER BY id").fetchall()
        mappings = db.execute("SELECT target_id FROM legacy_id_maps WHERE target_table=? ORDER BY target_id",
                              (table,)).fetchall()
        if [r[0] for r in rows] != sorted(set(m[0] for m in mappings)):
            raise Rejected("crosswalk_mismatch")
        digest_rows[table] = stage.digest(rows)
        total += len(rows)
    maps = db.execute("SELECT * FROM legacy_id_maps ORDER BY id").fetchall()
    if any(m[8] != run[0][0] or m[4] not in TARGETS for m in maps):
        raise Rejected("crosswalk_count")
    digest_rows["legacy_id_maps"] = stage.digest(maps)
    digest_rows["migration_runs"] = stage.digest(db.execute("SELECT * FROM migration_runs").fetchall())
    return {**result, "native_rows": total, "native_digest": stage.digest(digest_rows)}


def fresh_laravel(path):
    # Never accept an externally supplied application database. The caller creates
    # a temporary private directory and this function creates a new exclusive file.
    if (stage.REPO / "bootstrap/cache/config.php").exists():
        raise Rejected("cached_config")
    fd = os.open(path, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
    os.close(fd)
    env = {**os.environ, "APP_ENV": "testing", "DB_CONNECTION": "sqlite",
           "DB_DATABASE": str(path), "DB_URL": "", "DB_FOREIGN_KEYS": "true",
           "APP_CONFIG_CACHE": str(path.parent / "nonexistent-config.php"),
           "MAIL_MAILER": "array", "QUEUE_CONNECTION": "sync",
           "CACHE_STORE": "array", "SESSION_DRIVER": "array", "DB_HOST": "127.0.0.1",
           "DB_USERNAME": "quiznext_rehearsal_disabled", "DB_PASSWORD": "", "DB_SOCKET": "",
           "REDIS_URL": "", "REDIS_HOST": "127.0.0.1"}
    # No seeds, no application users, no external connection.
    subprocess.run(["php", "artisan", "migrate", "--database=sqlite", "--force", "--no-interaction"],
                   cwd=stage.REPO, env=env, check=True, timeout=120,
                   stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)


def run(workspace):
    workspace = stage.private_dir(workspace)
    path = workspace / "native-rehearsal.sqlite"
    with tempfile.TemporaryDirectory(dir=workspace) as tmp:
        fresh = Path(tmp) / "native.sqlite"
        fresh_laravel(fresh)
        with closing(stage.read_db(workspace / "rehearsal.sqlite")) as source:
            with closing(sqlite3.connect(fresh)) as db:
                db.execute("PRAGMA foreign_keys=ON")
                result = load(db, source)
        if path.exists():
            with closing(stage.read_db(path)) as db:
                if verify(db) != result:
                    raise Rejected("existing_native_rehearsal_differs")
        else:
            os.link(fresh, path)
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--workspace", required=True)
    parser.add_argument("--synthetic-only", required=True, action="store_true")
    args = parser.parse_args()
    try:
        print(stage.canonical(run(args.workspace)))
    except (OSError, ValueError, sqlite3.Error, subprocess.SubprocessError):
        print("Native synthetic rehearsal rejected.", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
