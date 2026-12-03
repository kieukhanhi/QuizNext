"""Independent source-to-target reconciliation of synthetic rehearsals only.

Read original JSONL and both private SQLite ledgers read-only. Rebuild in a fresh
scratch directory for determinism, plus independent checks of primary mappings,
values and relationships. Never connect to a live application database.
"""
import argparse
import collections
import csv
from decimal import Decimal, InvalidOperation
import hashlib
import io
import json
import os
import sqlite3
import subprocess
import sys
import tempfile
from contextlib import closing
from pathlib import Path

import native_load as native
import rehearsal as stage

PRIMARY = {
    "eapp_users_group": "employee_groups", "eapp_users": "employees",
    "eapp_evaluations": "evaluation_cycles", "eapp_quiz_category": "question_categories",
    "eapp_quiz_bank": "questions", "eapp_quiz_exam": "exams",
    "eapp_quiz_result": "exam_attempts", "eapp_quiz_result_log": "exam_attempts",
    "eapp_attitude_criterias": "assessment_criteria", "eapp_attitude_results": "assessments",
    "eapp_sale_performances": "performance_results", "eapp_passport_quizz": "passport_tasks",
    "eapp_passport_result": "passport_submissions", "eapp_passport_feedback": "passport_feedback",
    "eapp_users_feedback": "support_feedback", "eapp_help": "help_articles",
    "eapp_article": "legacy_archives",
}
EXTRA = {
    "eapp_users": {"users"}, "eapp_evaluations": {"cycle_versions"},
    "eapp_quiz_bank": {"question_versions", "question_options"},
    "eapp_quiz_exam": {"exam_versions", "exam_version_groups", "exam_rules"},
    "eapp_quiz_result": {"evaluation_participants", "knowledge_results", "legacy_archives"},
    "eapp_quiz_result_log": {"evaluation_participants", "knowledge_results", "legacy_archives"},
    "eapp_attitude_criterias": {"assessment_templates", "assessment_template_versions", "legacy_archives"},
    "eapp_attitude_results": {"evaluation_participants", "assessment_answers", "legacy_archives"},
    "eapp_sale_performances": {"evaluation_participants", "legacy_archives"},
    "eapp_passport_quizz": {"passport_task_versions", "passport_task_groups", "legacy_archives"},
    "eapp_passport_result": {"passport_periods", "passport_task_versions", "passport_period_tasks", "legacy_archives"},
    "eapp_passport_feedback": {"legacy_archives"}, "eapp_users_feedback": {"legacy_archives"},
    "eapp_help": {"help_article_groups", "legacy_archives"},
}
SHARED = {"evaluation_participants", "assessment_templates", "assessment_template_versions",
          "passport_periods", "passport_period_tasks", "passport_task_versions"}
METRICS = {
    "eapp_quiz_result": ("knowledge_results", ("score", "raw_score"), ("percentage", "percentage")),
    "eapp_quiz_result_log": ("knowledge_results", ("score", "raw_score"), ("percentage", "percentage")),
    "eapp_attitude_results": ("assessments", ("score", "score")),
    "eapp_sale_performances": ("performance_results", ("score", "score")),
}
REPORT_FIELDS = ("table", "source", "migrated", "archive_only", "staging_quarantined",
                 "native_rejected", "crosswalk_links")


class Mismatch(ValueError):
    pass


def require(condition, reason):
    if not condition:
        raise Mismatch(reason)


def raw_scan(folder, ledger):
    """Read original input, compare each ordinal/key/digest/payload independently."""
    require({p.stem for p in folder.glob("*.jsonl")} == set(PRIMARY), "source_file_set")
    whole = hashlib.sha256()
    rows = {}
    total = 0
    for table in sorted(PRIMARY):
        path = folder / (table + ".jsonl")
        require(path.is_file() and not path.is_symlink(), "source_file_type")
        whole.update((table + "\n").encode())
        count = 0
        iterator = iter(ledger.execute(
            "SELECT ordinal,source_key,source_digest,payload,disposition,reasons FROM staged "
            "WHERE source_table=? ORDER BY ordinal", (table,)))
        with path.open("rb") as stream:
            while raw := stream.readline(stage.LIMIT + 1):
                count += 1
                total += 1
                require(len(raw) <= stage.LIMIT and total <= stage.MAX_ROWS, "source_limit")
                row = stage.parse(raw.decode("utf-8"))
                require(isinstance(row, dict), "source_shape")
                dh = stage.digest(row)
                pk = stage.MAP[table]["key"]
                key = (stage.key_of(row.get(pk)) or f"invalid:{count}") if pk else f"{dh}:{count}"
                item = next(iterator, None)
                require(item is not None and tuple(item[:4]) == (count, key, dh, stage.canonical(row)),
                        "source_staging_row_mismatch")
                whole.update((dh + "\n").encode())
                rows.setdefault((table, key), []).append((dh, row, item[4], json.loads(item[5])))
        require(next(iterator, None) is None, "source_staging_count_mismatch")
    return rows, whole.hexdigest()


def audit(source, workspace):
    source, workspace = stage.private_dir(source), stage.private_dir(workspace)
    require(source != workspace and source not in workspace.parents and workspace not in source.parents,
            "separate_workspace_required")
    with closing(stage.read_db(workspace / "rehearsal.sqlite")) as ledger, \
            closing(stage.read_db(workspace / "native-rehearsal.sqlite")) as db:
        ledger.execute("BEGIN")
        db.execute("BEGIN")
        staging = stage.reconcile(ledger)
        rows, snapshot = raw_scan(source, ledger)
        require(snapshot == staging["snapshot_digest"], "source_snapshot_mismatch")
        observed = native.verify(db)
        db.row_factory = sqlite3.Row
        run = db.execute("SELECT * FROM migration_runs").fetchall()
        require(len(run) == 1 and run[0]["snapshot_digest"] == snapshot
                and run[0]["source_system"] == native.SOURCE and run[0]["mapping_version"] == native.VERSION
                and observed["source_ledger_digest"] == staging["ledger_digest"], "run_manifest_mismatch")
        maps = collections.defaultdict(list)
        seen_target = collections.Counter()
        for m in db.execute("SELECT * FROM legacy_id_maps ORDER BY id"):
            pair = (m["source_table"], m["source_key"])
            target = m["target_table"]
            candidates = rows.get(pair, [])
            require(len(candidates) == 1 and candidates[0][2] in ("candidate", "archived")
                    and m["source_digest"] == candidates[0][0], "crosswalk_source_mismatch")
            require(m["source_system"] == native.SOURCE and m["run_id"] == run[0]["id"]
                    and target in ({PRIMARY[pair[0]]} | EXTRA.get(pair[0], set())),
                    "crosswalk_target_type_mismatch")
            require(m["target_slot"] and m["target_id"] > 0, "crosswalk_slot_mismatch")
            seen_target[(target, m["target_id"])] += 1
            require(target in SHARED or seen_target[(target, m["target_id"])] == 1,
                    "unexpected_shared_target")
            maps[pair].append(m)

        def mapped(pair, target, optional=False):
            found = [m["target_id"] for m in maps.get(pair, []) if m["target_table"] == target]
            require(len(found) == 1 or (optional and not found), "required_crosswalk_missing")
            return found[0] if found else None

        def ref(table, value, target, optional=False):
            if value in (None, "", 0, "0") and optional:
                return None
            return mapped((table, stage.key_of(value)), target, optional)

        def target_row(pair, target, optional=False):
            tid = mapped(pair, target, optional)
            if tid is None:
                return None
            item = db.execute(f"SELECT * FROM {target} WHERE id=?", (tid,)).fetchone()
            require(item is not None, "crosswalk_target_missing")
            return item

        def equal(actual, expected, code):
            require(actual == expected, code)

        def number(value):
            if value is None:
                return None
            try:
                d = Decimal(str(value))
                require(d.is_finite(), "nonfinite_score")
                return d
            except InvalidOperation:
                raise Mismatch("invalid_score") from None

        def employee_by_code(value, optional=False):
            if isinstance(value, str) and value.strip():
                matches = [p for p, entries in rows.items() if p[0] == "eapp_users"
                           and len(entries) == 1 and entries[0][1].get("code") == value]
                if len(matches) == 1:
                    return mapped(matches[0], "employees", optional)
            require(optional, "employee_code_mismatch")
            return None

        def opt_text(value):
            return None if value in (None, "") else value

        def group_ids(raw, scalar=False):
            if raw in (None, ""):
                return set()
            values = [raw] if scalar and stage.key_of(raw) else stage.parse(raw)
            return {ref("eapp_users_group", v, "employee_groups") for v in values}

        def children(pair, target):
            return [db.execute(f"SELECT * FROM {target} WHERE id=?", (m["target_id"],)).fetchone()
                    for m in maps[pair] if m["target_table"] == target]

        def participant(pair, employee, cycle):
            p = target_row(pair, "evaluation_participants")
            equal(p["employee_id"], employee, "participant_employee_mismatch")
            equal(p["cycle_id"], cycle, "participant_cycle_mismatch")
            return p["id"]

        counts = {t: dict.fromkeys(REPORT_FIELDS[1:], 0) for t in PRIMARY}
        stage_reasons = collections.Counter()
        totals = collections.defaultdict(lambda: {"source": Decimal(0), "target": Decimal(0), "compared": 0, "null": 0})
        for pair, entries in rows.items():
            table, key = pair
            count = counts[table]
            count["source"] += len(entries)
            count["crosswalk_links"] += len(maps.get(pair, []))
            for dh, row, disposition, reasons in entries:
                if disposition == "quarantined":
                    count["staging_quarantined"] += 1
                    stage_reasons.update(reasons)
                    require(not maps.get(pair), "quarantined_row_mapped")
                    continue
                if not maps.get(pair):
                    count["native_rejected"] += 1
                    continue
                count["archive_only" if table == "eapp_article" else "migrated"] += 1
                item = target_row(pair, PRIMARY[table])
                # Every archive is tied to precisely this source row, including
                # duplicate article occurrences and all historical revisions.
                if table == "eapp_article" or "legacy_archives" in EXTRA.get(table, set()):
                    arch = target_row(pair, "legacy_archives")
                    require(arch["source_table"] == table and arch["source_key"] == key
                            and arch["source_digest"] == dh and arch["run_id"] == run[0]["id"]
                            and arch["protected_ref"] == "synthetic-ledger:" + dh
                            and arch["state"] == "review_required", "archive_provenance_mismatch")
                if table == "eapp_users_group":
                    equal(item["code"], row["code"].strip().upper(), "group_code_mismatch")
                    equal(item["name"], row["group_name"].strip(), "group_name_mismatch")
                elif table == "eapp_users":
                    equal(item["code"], row["code"].strip().upper(), "employee_code_mismatch")
                    equal(item["full_name"], row["name"].strip(), "employee_name_mismatch")
                    equal(item["group_id"], ref("eapp_users_group", row["gid"], "employee_groups", True), "employee_group_mismatch")
                    equal(target_row(pair, "users")["employee_id"], item["id"], "account_employee_mismatch")
                elif table == "eapp_evaluations":
                    equal(item["name"], row["evaluation_name"].strip(), "cycle_name_mismatch")
                    equal(target_row(pair, "cycle_versions")["cycle_id"], item["id"], "cycle_version_mismatch")
                elif table == "eapp_quiz_category":
                    equal(item["name"], row["category_name"].strip(), "category_name_mismatch")
                elif table == "eapp_quiz_bank":
                    v = target_row(pair, "question_versions")
                    equal(v["question_id"], item["id"], "question_version_mismatch")
                    equal(v["prompt"], row["question"], "question_prompt_mismatch")
                    equal(v["category_id"], ref("eapp_quiz_category", row["quiz_cid"], "question_categories"), "question_category_mismatch")
                    equal(v["group_id"], ref("eapp_users_group", row["ugid"], "employee_groups", True), "question_group_mismatch")
                    opts = stage.parse(row["q_value"])
                    expected = [(i, opts[k], int(k == str(row["answers"]))) for i, k in enumerate(sorted(opts), 1)]
                    actual = sorted((o["ordinal"], o["label"], o["is_correct"]) for o in children(pair, "question_options"))
                    equal(actual, expected, "question_options_mismatch")
                    require(all(o["question_version_id"] == v["id"] for o in children(pair, "question_options")), "option_parent_mismatch")
                elif table == "eapp_quiz_exam":
                    v = target_row(pair, "exam_versions")
                    cycle = ref("eapp_evaluations", row["eid"], "evaluation_cycles")
                    equal(item["cycle_id"], cycle, "exam_cycle_mismatch")
                    equal(item["name"], row["quizze_name"], "exam_name_mismatch")
                    equal((v["exam_id"], v["cycle_id"], v["duration_seconds"]), (item["id"], cycle, int(row["quizze_time"])*60), "exam_version_mismatch")
                    expected_groups = {ref("eapp_users_group", s.strip(), "employee_groups") for s in str(row["gid"]).split(",")} if row["gid"] not in (None, "") else set()
                    group_rows = children(pair, "exam_version_groups")
                    equal({g["group_id"] for g in group_rows}, expected_groups, "exam_groups_mismatch")
                    rules = {(ref("eapp_quiz_category", r["chude"], "question_categories"), r["level"], int(r["question"])) for r in stage.parse(row["quizze_cate"])}
                    rule_rows = children(pair, "exam_rules")
                    equal({(r["category_id"], r["difficulty"], r["question_count"]) for r in rule_rows}, rules, "exam_rules_mismatch")
                    require(all(r["exam_version_id"] == v["id"] for r in group_rows + rule_rows), "exam_child_parent_mismatch")
                elif table in ("eapp_quiz_result", "eapp_quiz_result_log", "eapp_attitude_results", "eapp_sale_performances"):
                    employee = employee_by_code(row["code"]) if table == "eapp_sale_performances" else ref("eapp_users", row["uid"], "employees")
                    cycle = ref("eapp_evaluations", row["eval_id" if table == "eapp_attitude_results" else "eid"], "evaluation_cycles")
                    equal(item["participant_id"], participant(pair, employee, cycle), "result_participant_mismatch")
                    if table in ("eapp_quiz_result", "eapp_quiz_result_log"):
                        equal(item["cycle_id"], cycle, "attempt_cycle_mismatch")
                        equal(target_row(pair, "knowledge_results")["attempt_id"], item["id"], "knowledge_attempt_mismatch")
                    elif table == "eapp_attitude_results":
                        require(all(a["assessment_id"] == item["id"] for a in children(pair, "assessment_answers")), "assessment_answer_parent_mismatch")
                    target, *fields = METRICS[table]
                    result = target_row(pair, target)
                    for src, dst in fields:
                        left, right = number(row[src]), number(result[dst])
                        equal(left, right, "individual_score_mismatch")
                        metric = totals[f"{table}.{src}"]
                        if left is None:
                            metric["null"] += 1
                        else:
                            metric["source"] += left
                            metric["target"] += right
                            metric["compared"] += 1
                elif table == "eapp_attitude_criterias":
                    equal(item["prompt"], row["question"], "criterion_prompt_mismatch")
                    equal(json.loads(item["scale"]), [{"value":int(x["value"]), "label":x["label"]} for x in stage.parse(row["q_value"])], "criterion_scale_mismatch")
                    v = target_row(pair, "assessment_template_versions")
                    equal(item["template_version_id"], v["id"], "criterion_version_mismatch")
                    equal(v["template_id"], target_row(pair, "assessment_templates")["id"], "template_mismatch")
                elif table == "eapp_passport_quizz":
                    v = target_row(pair, "passport_task_versions")
                    equal(item["name"], row["name"], "passport_task_name_mismatch")
                    equal((v["task_id"], v["name"]), (item["id"], row["name"]), "passport_task_version_mismatch")
                    gs = children(pair, "passport_task_groups")
                    equal({g["group_id"] for g in gs}, group_ids(row["gid"]), "passport_task_groups_mismatch")
                    require(all(g["task_version_id"] == v["id"] for g in gs), "passport_group_parent_mismatch")
                elif table == "eapp_passport_result":
                    p = target_row(pair, "passport_periods")
                    v = target_row(pair, "passport_task_versions")
                    pt = target_row(pair, "passport_period_tasks")
                    equal((p["year"], p["period_no"]), (int(row["year"]), int(row["time"])), "passport_period_mismatch")
                    equal((v["task_id"], v["name"]), (ref("eapp_passport_quizz", row["pid"], "passport_tasks"), row["taskname"]), "passport_snapshot_mismatch")
                    equal((pt["period_id"], pt["task_version_id"]), (p["id"], v["id"]), "passport_period_task_mismatch")
                    equal((item["employee_id"], item["period_task_id"]), (ref("eapp_users", row["uid"], "employees"), pt["id"]), "passport_submission_owner_mismatch")
                    equal((item["task_name"], item["comment"], item["completed_on"]), (row["taskname"], opt_text(row["comment"]), opt_text(row["datecomplete"])), "passport_submission_content_mismatch")
                elif table == "eapp_passport_feedback":
                    sub_id = ref("eapp_passport_result", row["rid"], "passport_submissions")
                    sub = db.execute("SELECT employee_id FROM passport_submissions WHERE id=?", (sub_id,)).fetchone()
                    equal((item["submission_id"], sub[0]), (sub_id, ref("eapp_users", row["uid"], "employees")), "passport_feedback_owner_mismatch")
                    equal((item["body"], item["author_id"]), (row["feedback"], ref("eapp_users", row["admin_id"], "users", True)), "passport_feedback_content_mismatch")
                elif table == "eapp_users_feedback":
                    equal((item["employee_id"], item["group_id"], item["body"]), (employee_by_code(row["code"], True), ref("eapp_users_group", row["gid"], "employee_groups", True), row["note"]), "support_feedback_mismatch")
                elif table == "eapp_help":
                    equal((item["title"], item["body"]), (row["title"], opt_text(row["note"])), "help_content_mismatch")
                    gs = children(pair, "help_article_groups")
                    equal({g["group_id"] for g in gs}, group_ids(row["gid"], True), "help_groups_mismatch")
                    require(all(g["article_id"] == item["id"] for g in gs), "help_group_parent_mismatch")

        for table, c in counts.items():
            require(c["source"] == c["migrated"] + c["archive_only"] + c["staging_quarantined"] + c["native_rejected"], "row_balance_mismatch")
            equal(c["source"], staging["tables"][table]["source"], "staging_count_mismatch")
            equal(observed["tables"][table], {"loaded":c["migrated"]+c["archive_only"],
                  "rejected":c["native_rejected"], "not_candidate":c["staging_quarantined"]}, "native_stats_mismatch")
        require(not observed["unimplemented_source_tables"], "source_adapter_missing")
        # Independent original-data checks above; this additional replay uses
        # the same ETL implementation, and is not proof of correct mapping policy.
        with tempfile.TemporaryDirectory(dir=workspace) as tmp:
            scratch = Path(tmp)
            replay_stage = stage.run(source, scratch)
            require(replay_stage == staging, "staging_replay_mismatch")
            replay_native = native.run(scratch)
            require(replay_native == observed, "native_replay_mismatch")
        metrics = {k: {**v, "source": str(v["source"]), "target": str(v["target"])}
                   for k, v in sorted(totals.items())}
        return {
            "status": "PASS", "scope": "synthetic_sqlite_reconciliation",
            "release_ready": False, "mapping_version": native.VERSION,
            "snapshot_digest": snapshot, "native_digest": observed["native_digest"],
            "tables": [{"table":t, **counts[t]} for t in sorted(counts)],
            "totals": {f:sum(c[f] for c in counts.values()) for f in REPORT_FIELDS[1:]},
            "scores_loaded_subset": metrics, "staging_reason_occurrences": dict(stage_reasons),
            "native_rejection_reasons": observed["reasons"], "replay": "PASS",
            "exceptions_require_review": sum(c["staging_quarantined"]+c["native_rejected"]+c["archive_only"] for c in counts.values()),
        }


def csv_report(report):
    buffer = io.StringIO(newline="")
    writer = csv.DictWriter(buffer, fieldnames=REPORT_FIELDS)
    writer.writeheader()
    writer.writerows(report["tables"])
    return buffer.getvalue()


def write_reports(workspace, report):
    """Exclusive private files. Never overwrite a previous report."""
    workspace = stage.private_dir(workspace)
    files = {"reconciliation.json": json.dumps(report, ensure_ascii=False, indent=2) + "\n",
             "reconciliation.csv": csv_report(report)}
    require(not any(os.path.lexists(workspace / n) for n in files), "report_exists")
    created = []
    try:
        for name, content in files.items():
            path = workspace / name
            fd = os.open(path, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
            created.append(path)
            with os.fdopen(fd, "w", encoding="utf-8", newline="") as stream:
                stream.write(content)
    except OSError:
        for path in created:
            path.unlink(missing_ok=True)
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", required=True)
    parser.add_argument("--workspace", required=True)
    parser.add_argument("--synthetic-only", required=True, action="store_true")
    parser.add_argument("--write-reports", action="store_true")
    args = parser.parse_args()
    try:
        report = audit(args.source, args.workspace)
        if args.write_reports:
            write_reports(args.workspace, report)
        print(stage.canonical(report))
    except (Mismatch, native.Rejected) as exc:
        # Only our fixed reason codes, never raw data or SQL errors.
        print(stage.canonical({"status":"FAIL","reason":str(exc),"release_ready":False}))
        return 1
    except (OSError, ValueError, TypeError, KeyError, IndexError, sqlite3.Error,
            subprocess.SubprocessError, RecursionError):
        print(stage.canonical({"status":"FAIL","reason":"invalid_or_unreadable_rehearsal","release_ready":False}))
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
