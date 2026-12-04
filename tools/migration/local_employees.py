"""Prepare employee and manager records in a private preview, never in the app DB."""
import argparse
from collections import Counter, defaultdict
from contextlib import closing
import datetime
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile

import local_catalog as catalog
import local_sql_intake as intake

VERSION = "local-employees-v1"
RELATIONS = ("code_team_leader", "code_sales_sup", "code_rsm")


def normalized(value):
    return (value or "").strip().upper()


def date_value(value):
    if value in (None, "", "0000-00-00", "0000-00-00 00:00:00"):
        return None, False
    # Preserve the source datetime in intake. Only a date is projected here.
    if not re.fullmatch(r"\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2}:\d{2})?", value):
        return None, True
    try:
        return datetime.datetime.fromisoformat(value).date().isoformat(), False
    except ValueError:
        return None, True


def cyclic_edges(nodes, edges):
    # Iterative SCC: linear time, no Python recursion limit on large hierarchies.
    adj, rev = defaultdict(set), defaultdict(set)
    for a, b, _ in edges:
        adj[a].add(b)
        rev[b].add(a)
    visited, order = set(), []
    for root in nodes:
        if root in visited:
            continue
        visited.add(root)
        stack = [(root, iter(adj[root]))]
        while stack:
            a, it = stack[-1]
            b = next(it, None)
            if b is None:
                order.append(a)
                stack.pop()
            elif b not in visited:
                visited.add(b)
                stack.append((b, iter(adj[b])))
    component, sizes = {}, {}
    for root in reversed(order):
        if root in component:
            continue
        component[root] = root
        todo = [root]
        size = 0
        while todo:
            a = todo.pop()
            size += 1
            for b in rev[a]:
                if b not in component:
                    component[b] = root
                    todo.append(b)
        sizes[root] = size
    return {(a, b, field) for a, b, field in edges
            if component[a] == component[b] and sizes[component[a]] > 1}


def plan(db, prepared):
    source = catalog.records(db, "eapp_users")
    keys = Counter(k for _, k, _ in source)
    codes = Counter(normalized(r.get("code")) for _, _, r in source)
    groups = [(i, *row) for i, row in enumerate(prepared["group_candidates"], 1)]
    positions = [(i, *row) for i, row in enumerate(prepared["position_candidates"], 1)]
    gids = {r[1]: r[0] for r in groups}
    titles = {r[1]: r[0] for r in positions}
    employees, rejected, accounts, issues = [], [], [], []
    by_code, accepted = {}, {}
    # First pass: allocate independent preview IDs only, never reuse legacy IDs.
    for ordinal, key, r in source:
        code = normalized(r.get("code"))
        name = catalog.label(r.get("name"), 255)
        gid = gids.get(r.get("gid"))
        title = catalog.label(r.get("title"), 255)
        position = titles.get(title)
        location = catalog.label(r.get("location"), 255)
        starts, bad_start = date_value(r.get("starting_day"))
        ends, bad_end = date_value(r.get("stopping_day"))
        reasons = []
        if key is None or keys[key] != 1:
            reasons.append("invalid_or_duplicate_key")
        if not re.fullmatch(r"[A-Z0-9._-]{1,100}", code) or codes[code] != 1:
            reasons.append("invalid_or_duplicate_code")
        if name is None:
            reasons.append("invalid_name")
        if gid is None:
            reasons.append("unresolved_group")
        if title is not None and position is None:
            reasons.append("unresolved_position")
        if reasons:
            rejected.append((ordinal, intake.canonical(reasons)))
            continue
        eid = len(employees) + 1
        if bad_start:
            issues.append((eid, "invalid_started_on"))
        if bad_end:
            issues.append((eid, "invalid_ended_on"))
        if starts and ends and ends < starts:
            issues.append((eid, "date_order_requires_review"))
            starts = ends = None
        if position is None:
            issues.append((eid, "position_missing_or_invalid"))
        if location is None and (r.get("location") or "").strip():
            issues.append((eid, "location_invalid"))
        # No approved mapping of historical status into current employment.
        employees.append((eid, key, ordinal, code, name, gid, position, None,
                          location, "inactive", r.get("status"), starts, ends))
        by_code[code] = eid
        accepted[eid] = r
        # Preview only: no password, email, grants or reset token.
        if code == "ADMIN" or len(code) < 3:
            issues.append((eid, "login_requires_review"))
        else:
            accounts.append((eid, code.lower(), "pending", 1))
    # Second pass: resolve observed manager codes after every employee exists.
    edges, manager_issues = [], []
    missing = Counter()
    for eid, row in accepted.items():
        for field in RELATIONS:
            raw = row.get(field)
            code = normalized(raw)
            if not code or code == "0":
                missing[field] += 1
                continue
            manager = by_code.get(code)
            if manager is None:
                manager_issues.append((eid, field, "unresolved_manager"))
            elif manager == eid:
                manager_issues.append((eid, field, "self_reference"))
            else:
                edges.append((eid, manager, field))
    cycles = cyclic_edges(accepted, edges)
    managers = []
    for eid, manager, field in edges:
        if (eid, manager, field) in cycles:
            manager_issues.append((eid, field, "cyclic_relationship"))
        else:
            # Field denotes observed evidence, not approved permission or effective date.
            managers.append((eid, manager, field, "review_required"))
    report = {
        "version": VERSION, "source_employees": len(source),
        "employees_prepared": len(employees), "employees_quarantined": len(rejected),
        "groups_prepared": len(groups), "positions_prepared": len(positions),
        "org_units_prepared": 0, "group_links": len(employees),
        "position_links": sum(r[6] is not None for r in employees),
        "accounts_pending_preview": len(accounts),
        "employee_issues": dict(Counter(reason for _, reason in issues)),
        "manager_links_by_field": dict(Counter(field for _, _, field, _ in managers)),
        "manager_missing_by_field": dict(missing),
        "manager_issues": dict(Counter(field + ":" + reason for _, field, reason in manager_issues)),
        "manager_links_prepared": len(managers), "manager_links_quarantined": len(manager_issues),
        "role_grants": 0, "operational_rows_loaded": 0, "release_ready": False,
        "organization_mapping_approved": False, "status_mapping_approved": False,
    }
    return {
        "manifest": [(VERSION, catalog.source_digest(db),
                      intake.digest(prepared), intake.canonical(report))],
        "group_candidates": groups, "position_candidates": positions,
        "org_unit_candidates": [], "employee_candidates": employees,
        "employee_quarantine": rejected, "employee_issues": issues,
        "account_candidates": accounts, "manager_candidates": managers,
        "manager_quarantine": manager_issues,
    }, report


SCHEMA = """
CREATE TABLE manifest(version TEXT NOT NULL, source_digest TEXT NOT NULL,
 catalog_digest TEXT NOT NULL, report TEXT NOT NULL);
CREATE TABLE group_candidates(id INTEGER PRIMARY KEY, legacy_gid TEXT UNIQUE NOT NULL,
 code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, level INTEGER, state TEXT NOT NULL CHECK(state='inactive'),
 source_status TEXT);
CREATE TABLE position_candidates(id INTEGER PRIMARY KEY, source_title TEXT UNIQUE NOT NULL,
 code TEXT UNIQUE NOT NULL, name TEXT NOT NULL, state TEXT NOT NULL CHECK(state='inactive'),
 employee_count INTEGER NOT NULL);
CREATE TABLE org_unit_candidates(id INTEGER PRIMARY KEY, code TEXT UNIQUE NOT NULL);
CREATE TABLE employee_candidates(id INTEGER PRIMARY KEY, legacy_uid TEXT UNIQUE NOT NULL,
 source_ordinal INTEGER UNIQUE NOT NULL, code TEXT UNIQUE NOT NULL, full_name TEXT NOT NULL,
 group_id INTEGER NOT NULL REFERENCES group_candidates(id),
 position_id INTEGER REFERENCES position_candidates(id),
 org_unit_id INTEGER REFERENCES org_unit_candidates(id), location TEXT,
 employment_status TEXT NOT NULL CHECK(employment_status='inactive'), source_status TEXT,
 started_on TEXT, ended_on TEXT);
CREATE TABLE employee_quarantine(source_ordinal INTEGER PRIMARY KEY, reasons TEXT NOT NULL);
CREATE TABLE employee_issues(employee_id INTEGER REFERENCES employee_candidates(id), reason TEXT NOT NULL,
 PRIMARY KEY(employee_id,reason));
CREATE TABLE account_candidates(employee_id INTEGER PRIMARY KEY REFERENCES employee_candidates(id),
 login TEXT NOT NULL UNIQUE, state TEXT NOT NULL CHECK(state='pending'),
 password_reset_required INTEGER NOT NULL CHECK(password_reset_required=1));
CREATE TABLE manager_candidates(employee_id INTEGER REFERENCES employee_candidates(id),
 manager_id INTEGER NOT NULL REFERENCES employee_candidates(id), source_field TEXT NOT NULL,
 state TEXT NOT NULL CHECK(state='review_required'), PRIMARY KEY(employee_id,source_field),
 CHECK(employee_id<>manager_id));
CREATE TABLE manager_quarantine(employee_id INTEGER REFERENCES employee_candidates(id),
 source_field TEXT NOT NULL, reason TEXT NOT NULL, PRIMARY KEY(employee_id,source_field));
"""
WIDTHS = {"manifest":4,"group_candidates":7,"position_candidates":6,"org_unit_candidates":2,
          "employee_candidates":13,"employee_quarantine":2,"employee_issues":2,
          "account_candidates":4,"manager_candidates":4,"manager_quarantine":3}


def verify(db, expected):
    catalog.verify(db, expected)
    if db.execute("PRAGMA foreign_key_check").fetchall():
        raise intake.IntakeError("employee preview foreign key failure")


def run(operation, workspace):
    folder = intake.private_path(workspace, directory=True)
    with closing(catalog.read_only(folder / "local-intake.sqlite")) as db:
        db.execute("BEGIN")
        prepared, _ = catalog.plan(db)
        with closing(catalog.read_only(folder / "catalog-preview.sqlite")) as prev:
            prev.execute("BEGIN")
            catalog.verify(prev, prepared)
        expected, report = plan(db, prepared)
    target = folder / "employee-preview.sqlite"
    if operation == "dry-run":
        return report
    if operation == "verify":
        with closing(catalog.read_only(target)) as db:
            db.execute("BEGIN")
            verify(db, expected)
        return report
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("employee preview exists; use new workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch = Path(tmp) / "employees.sqlite"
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
        print("Employee preview rejected: " + str(exc), file=sys.stderr)
        return 2
    except (OSError, ValueError, sqlite3.Error, RecursionError):
        print("Employee preview failed: input, storage or format error", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
