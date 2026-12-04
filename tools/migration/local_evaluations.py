"""Prepare evaluation cycles and historical participation evidence; no app DB."""
import argparse
from collections import Counter, defaultdict
from contextlib import closing
import os
import json
from pathlib import Path
import sqlite3
import sys
import tempfile

import local_catalog as catalog
import local_employees as employees
import local_sql_intake as intake

VERSION = "local-evaluations-v1"
SOURCES = {
    "eapp_quiz_result": ("uid", "eid"),
    "eapp_quiz_result_log": ("uid", "eid"),
    "eapp_attitude_results": ("uid", "eval_id"),
    "eapp_sale_performances": ("code", "eid"),
}


def plan(db, prepared):
    raw_cycles = catalog.records(db, "eapp_evaluations")
    keys = Counter(key for _, key, _ in raw_cycles)
    cycles, versions, rejected = [], [], []
    for ordinal, key, row in raw_cycles:
        name = catalog.label(row.get("evaluation_name"), 255)
        reasons = []
        if key is None or keys[key] != 1:
            reasons.append("invalid_or_duplicate_cycle_key")
        if name is None:
            reasons.append("invalid_cycle_name")
        if reasons:
            rejected.append((ordinal, intake.canonical(reasons)))
            continue
        cid = len(cycles) + 1
        cycles.append((cid, key, ordinal, "LEGACY-EVAL-" + key, name, "draft",
                       row.get("status"), None, None))
        versions.append((cid, cid, 1, "draft", intake.canonical({
            "legacy_preview": True, "policy_approved": False})))
    cycle_ids = {r[1]: r[0] for r in cycles}
    employee_ids = {r[1]: r[0] for r in prepared["employee_candidates"]}
    # Exact source code only. Never resolve performance to an inferred or latest employee.
    codes = defaultdict(list)
    for _, key, row in catalog.records(db, "eapp_users"):
        code = row.get("code")
        if code and code.strip():
            codes[code].append(key)
    participants, evidence, quarantine = [], [], []
    pairs = {}
    counts = {}
    for table, (employee_field, cycle_field) in SOURCES.items():
        rows = catalog.records(db, table)
        counts[table] = {"source": len(rows), "linked": 0, "quarantined": 0}
        for ordinal, key, row in rows:
            cid = cycle_ids.get(row.get(cycle_field))
            raw_employee = row.get(employee_field)
            if employee_field == "code":
                matches = codes.get(raw_employee, [])
                uid = employee_ids.get(matches[0]) if len(matches) == 1 else None
            else:
                uid = employee_ids.get(raw_employee)
            reasons = []
            if cid is None:
                reasons.append("unresolved_cycle")
            if uid is None:
                reasons.append("unresolved_employee")
            digest = intake.digest(row)
            # Each row retains its source ordinal even when source keys or pairs repeat.
            # Do not discard historical evidence, including zero scores or blank answers.
            if reasons:
                quarantine.append((table, ordinal, key, digest, intake.canonical(reasons)))
                counts[table]["quarantined"] += 1
                continue
            pair = (cid, uid)
            if pair not in pairs:
                pid = len(participants) + 1
                pairs[pair] = pid
                participants.append((pid, cid, cid, uid, None, "unknown",
                                     intake.canonical({"legacy_evidence": True,
                                                       "scope_unverified": True})))
            evidence.append((table, ordinal, key, digest, pairs[pair], cid, uid))
            counts[table]["linked"] += 1
    # Exam definitions are not participant evidence. Preserve cycle reference for next step.
    exam_refs = []
    for ordinal, key, row in catalog.records(db, "eapp_quiz_exam"):
        cid = cycle_ids.get(row.get("eid"))
        exam_refs.append((ordinal, key, intake.digest(row), cid,
                          "resolved" if cid is not None else "unresolved_cycle"))
    per_cycle = Counter(r[1] for r in participants)
    employee_keys = [(r[0], r[1]) for r in prepared["employee_candidates"]]
    report = {
        "version": VERSION, "source_cycles": len(raw_cycles),
        "cycles_prepared": len(cycles), "cycles_quarantined": len(rejected),
        "versions_prepared": len(versions), "employees_available": len(employee_keys),
        "participants_prepared": len(participants),
        "participants_by_legacy_cycle": {r[1]: per_cycle[r[0]] for r in cycles},
        "evidence": counts, "evidence_linked": len(evidence),
        "evidence_quarantined": len(quarantine),
        "evidence_issues": dict(Counter(reason for r in quarantine
                                       for reason in json.loads(r[4]))),
        "exam_cycle_refs": dict(Counter(r[4] for r in exam_refs)),
        "eligibility_approved": False, "scoring_policy_approved": False,
        "operational_rows_loaded": 0, "release_ready": False,
    }
    return {
        "manifest": [(VERSION, catalog.source_digest(db), intake.digest(prepared),
                      intake.canonical(report))],
        "employee_crosswalk": employee_keys, "cycle_candidates": cycles,
        "cycle_version_candidates": versions, "cycle_quarantine": rejected,
        "participant_candidates": participants, "participant_evidence": evidence,
        "evidence_quarantine": quarantine, "exam_cycle_refs": exam_refs,
    }, report


SCHEMA = """
CREATE TABLE manifest(version TEXT NOT NULL, source_digest TEXT NOT NULL,
 employee_digest TEXT NOT NULL, report TEXT NOT NULL);
CREATE TABLE employee_crosswalk(id INTEGER PRIMARY KEY, legacy_uid TEXT UNIQUE NOT NULL);
CREATE TABLE cycle_candidates(id INTEGER PRIMARY KEY, legacy_eid TEXT UNIQUE NOT NULL,
 source_ordinal INTEGER UNIQUE NOT NULL, code TEXT UNIQUE NOT NULL, name TEXT NOT NULL,
 state TEXT NOT NULL CHECK(state='draft'), source_status TEXT, starts_at TEXT, ends_at TEXT,
 CHECK(starts_at IS NULL AND ends_at IS NULL));
CREATE TABLE cycle_version_candidates(id INTEGER PRIMARY KEY,
 cycle_id INTEGER NOT NULL REFERENCES cycle_candidates(id), revision INTEGER NOT NULL CHECK(revision=1),
 state TEXT NOT NULL CHECK(state='draft'), config TEXT NOT NULL,
 UNIQUE(cycle_id,revision), UNIQUE(id,cycle_id));
CREATE TABLE cycle_quarantine(source_ordinal INTEGER PRIMARY KEY, reasons TEXT NOT NULL);
CREATE TABLE participant_candidates(id INTEGER PRIMARY KEY,
 cycle_id INTEGER NOT NULL REFERENCES cycle_candidates(id), cycle_version_id INTEGER NOT NULL,
 employee_id INTEGER NOT NULL REFERENCES employee_crosswalk(id),
 group_id INTEGER CHECK(group_id IS NULL), eligibility_state TEXT NOT NULL CHECK(eligibility_state='unknown'),
 scope_snapshot TEXT NOT NULL, UNIQUE(cycle_id,employee_id),
 UNIQUE(id,cycle_id,employee_id),
 FOREIGN KEY(cycle_version_id,cycle_id) REFERENCES cycle_version_candidates(id,cycle_id));
CREATE TABLE participant_evidence(source_table TEXT NOT NULL, source_ordinal INTEGER NOT NULL,
 source_key TEXT, payload_digest TEXT NOT NULL, participant_id INTEGER NOT NULL,
 cycle_id INTEGER NOT NULL, employee_id INTEGER NOT NULL,
 PRIMARY KEY(source_table,source_ordinal),
 FOREIGN KEY(participant_id,cycle_id,employee_id) REFERENCES participant_candidates(id,cycle_id,employee_id));
CREATE TABLE evidence_quarantine(source_table TEXT NOT NULL, source_ordinal INTEGER NOT NULL,
 source_key TEXT, payload_digest TEXT NOT NULL, reasons TEXT NOT NULL,
 PRIMARY KEY(source_table,source_ordinal));
CREATE TABLE exam_cycle_refs(source_ordinal INTEGER PRIMARY KEY, source_key TEXT,
 payload_digest TEXT NOT NULL, cycle_id INTEGER REFERENCES cycle_candidates(id),
 state TEXT NOT NULL CHECK(state IN ('resolved','unresolved_cycle')),
 CHECK((cycle_id IS NOT NULL) = (state='resolved')));
"""
WIDTHS = {"manifest":4, "employee_crosswalk":2, "cycle_candidates":9,
          "cycle_version_candidates":5, "cycle_quarantine":2,
          "participant_candidates":7, "participant_evidence":7,
          "evidence_quarantine":5, "exam_cycle_refs":5}


def verify(db, expected):
    catalog.verify(db, expected)
    if db.execute("PRAGMA foreign_key_check").fetchall():
        raise intake.IntakeError("evaluation preview foreign key failure")


def run(operation, workspace):
    folder = intake.private_path(workspace, directory=True)
    with closing(catalog.read_only(folder / "local-intake.sqlite")) as db:
        db.execute("BEGIN")
        catalogs, _ = catalog.plan(db)
        with closing(catalog.read_only(folder / "catalog-preview.sqlite")) as previous:
            previous.execute("BEGIN")
            catalog.verify(previous, catalogs)
        prepared, _ = employees.plan(db, catalogs)
        with closing(catalog.read_only(folder / "employee-preview.sqlite")) as previous:
            previous.execute("BEGIN")
            employees.verify(previous, prepared)
        expected, report = plan(db, prepared)
    target = folder / "evaluation-preview.sqlite"
    if operation == "dry-run":
        return report
    if operation == "verify":
        with closing(catalog.read_only(target)) as db:
            db.execute("BEGIN")
            verify(db, expected)
        return report
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("evaluation preview exists; use new workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch = Path(tmp) / "evaluation.sqlite"
        fd = os.open(scratch, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        os.close(fd)
        with closing(sqlite3.connect(scratch)) as db:
            db.execute("PRAGMA foreign_keys=ON")
            db.executescript(SCHEMA)
            with db:
                for table, rows in expected.items():
                    db.executemany("INSERT INTO " + table + " VALUES (" +
                                   ",".join("?" for _ in range(WIDTHS[table])) + ")", rows)
            verify(db, expected)
        os.link(scratch, target)
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=["dry-run","stage","verify"])
    parser.add_argument("--workspace", required=True)
    args = parser.parse_args()
    try:
        print(intake.canonical(run(args.operation,args.workspace)))
    except intake.IntakeError as exc:
        print("Evaluation preview rejected: " + str(exc), file=sys.stderr)
        return 2
    except (OSError, ValueError, sqlite3.Error, RecursionError):
        print("Evaluation preview failed: input, storage or format error", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
