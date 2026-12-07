"""Build an isolated catalog preview from verified local intake; no application DB."""
import argparse
from collections import Counter
from contextlib import closing
import hashlib
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile

import local_sql_intake as intake

VERSION = "local-catalog-v1"


def label(value, limit):
    if not isinstance(value, str):
        return None
    value = value.strip()
    if not value or len(value) > limit or any(ord(c) < 32 for c in value):
        return None
    return value


def records(db, table):
    return [(n, k, json.loads(p)) for n, k, p in db.execute(
        "SELECT ordinal,source_key,payload FROM intake_rows WHERE source_table=? ORDER BY ordinal",
        (table,))]


def source_digest(db):
    h = hashlib.sha256()
    h.update(intake.canonical(db.execute("SELECT * FROM intake_manifest").fetchall()).encode())
    for row in db.execute("SELECT * FROM intake_rows ORDER BY source_table,ordinal"):
        h.update(intake.canonical(row).encode())
        h.update(b"\n")
    return h.hexdigest()


def plan(db):
    intake.verify(db)
    groups = records(db, "eapp_users_group")
    employees = records(db, "eapp_users")
    keys = Counter(k for _, k, _ in groups)
    codes = Counter((r.get("code") or "").strip().upper() for _, _, r in groups)
    good, rejects = [], []
    for ordinal, key, r in groups:
        code = (r.get("code") or "").strip().upper()
        name = label(r.get("group_name"), 255)
        raw_level = r.get("level")
        level = None
        reasons = []
        if key is None or keys[key] != 1:
            reasons.append("invalid_or_duplicate_key")
        if not re.fullmatch(r"[A-Z0-9._-]{1,100}", code) or codes[code] != 1:
            reasons.append("invalid_or_duplicate_code")
        if name is None:
            reasons.append("invalid_name")
        if raw_level not in (None, ""):
            if re.fullmatch(r"[0-9]{1,9}", raw_level):
                level = int(raw_level)
            else:
                reasons.append("invalid_level")
        if reasons:
            rejects.append((ordinal, intake.canonical(reasons)))
        else:
            good.append((key, code, name, level, "inactive", r.get("status")))
    # Exact trimmed observed titles, no assumed expansion or role grant.
    titles = Counter()
    locations = Counter()
    blank_titles = invalid_titles = blank_locations = invalid_locations = 0
    for _, _, row in employees:
        for field, counter, limit in (("title", titles, 255), ("location", locations, 255)):
            value = row.get(field)
            normalized = label(value, limit)
            if normalized is not None:
                counter[normalized] += 1
            elif field == "title":
                if value is None or not value.strip():
                    blank_titles += 1
                else:
                    invalid_titles += 1
            elif value is None or not value.strip():
                blank_locations += 1
            else:
                invalid_locations += 1
    # Codes are stable for exact trimmed titles; original case is not merged.
    positions = [(title, "LEGACY-POS-" + hashlib.sha256(title.encode("utf-8")).hexdigest(),
                  title, "inactive", count) for title, count in sorted(titles.items())]
    if len({r[1] for r in positions}) != len(positions):
        raise intake.IntakeError("position code collision")
    known = {r[0] for r in good}
    group_counts = Counter()
    for _, _, row in employees:
        gid = row.get("gid")
        group_counts["resolved" if gid in known else
                     "missing" if gid in (None, "", "0") else "unresolved"] += 1
    report = {
        "version": VERSION, "source_employees": len(employees),
        "source_groups": len(groups), "groups_prepared": len(good),
        "groups_quarantined": len(rejects), "group_references": dict(group_counts),
        "positions_prepared": len(positions), "blank_titles": blank_titles,
        "invalid_titles": invalid_titles, "locations_observed": len(locations),
        "blank_locations": blank_locations, "invalid_locations": invalid_locations,
        "org_units_prepared": 0, "organization_mapping_approved": False,
        "operational_rows_loaded": 0, "release_ready": False,
    }
    return {"group_candidates": sorted(good), "group_quarantine": rejects,
            "position_candidates": positions, "location_observations": sorted(locations.items()),
            "manifest": [(VERSION, source_digest(db), intake.canonical(report))]}, report


SCHEMA = """
CREATE TABLE manifest(version TEXT NOT NULL, source_digest TEXT NOT NULL, report TEXT NOT NULL);
CREATE TABLE group_candidates(legacy_gid TEXT PRIMARY KEY, code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL, level INTEGER, state TEXT NOT NULL CHECK(state='inactive'), source_status TEXT);
CREATE TABLE group_quarantine(source_ordinal INTEGER PRIMARY KEY, reasons TEXT NOT NULL);
CREATE TABLE position_candidates(source_title TEXT PRIMARY KEY, code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL, state TEXT NOT NULL CHECK(state='inactive'), employee_count INTEGER NOT NULL);
CREATE TABLE location_observations(source_location TEXT PRIMARY KEY, employee_count INTEGER NOT NULL);
"""
TABLES = {"manifest": 3, "group_candidates": 6, "group_quarantine": 2,
          "position_candidates": 5, "location_observations": 2}


def read_only(path):
    path = intake.plain_path(path)
    if not path.is_file():
        raise intake.IntakeError("required staging file missing")
    if os.name == "posix" and path.stat().st_mode & 0o077:
        raise intake.IntakeError("staging file must be private")
    return sqlite3.connect(path.as_uri() + "?mode=ro", uri=True)


def verify(db, expected):
    if db.execute("PRAGMA integrity_check").fetchall() != [("ok",)]:
        raise intake.IntakeError("catalog integrity check failed")
    for table, rows in expected.items():
        actual = db.execute("SELECT * FROM " + table).fetchall()
        if Counter(actual) != Counter(rows):
            raise intake.IntakeError("catalog/source reconciliation failed: " + table)


def run(operation, workspace):
    folder = intake.private_path(workspace, directory=True)
    with closing(read_only(folder / "local-intake.sqlite")) as db:
        db.execute("BEGIN")
        expected, report = plan(db)
    target = folder / "catalog-preview.sqlite"
    if operation == "dry-run":
        return report
    if operation == "verify":
        with closing(read_only(target)) as db:
            db.execute("BEGIN")
            verify(db, expected)
        return report
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("catalog exists; use a new stage workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch = Path(tmp) / "catalog.sqlite"
        fd = os.open(scratch, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        os.close(fd)
        with closing(sqlite3.connect(scratch)) as db:
            db.executescript(SCHEMA)
            with db:
                for table, rows in expected.items():
                    db.executemany("INSERT INTO " + table + " VALUES (" +
                                   ",".join("?" for _ in range(TABLES[table])) + ")", rows)
            verify(db, expected)
        os.link(scratch, target)
    return report


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=["dry-run", "stage", "verify"])
    parser.add_argument("--workspace", required=True)
    args = parser.parse_args()
    try:
        print(intake.canonical(run(args.operation, args.workspace)))
    except intake.IntakeError as exc:
        print("Catalog rejected: " + str(exc), file=sys.stderr)
        return 2
    except (OSError, ValueError, sqlite3.Error, RecursionError):
        print("Catalog failed: input, storage or format error", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
