"""Prepare historical result previews with exact score lexemes and source provenance."""
import argparse
from collections import Counter
from contextlib import closing
from decimal import Decimal, InvalidOperation
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile

import local_catalog as catalog
import local_employees as employees
import local_evaluations as evaluations
import local_quiz as quiz
import local_sql_intake as intake

VERSION = "local-results-v1"
KINDS = {
    "eapp_quiz_result": "knowledge",
    "eapp_quiz_result_log": "knowledge",
    "eapp_attitude_results": "attitude",
    "eapp_sale_performances": "performance",
}
CRITERIA = "eapp_attitude_criterias"


def score_issue(value, required=False):
    """Check decimal compatibility without rewriting or calculating any score."""
    if value is None or value == "":
        return "missing_score" if required else "blank_score"
    if not isinstance(value, str) or len(value) > 100 or not re.fullmatch(r"[+-]?[0-9]+(?:\.[0-9]+)?", value):
        return "invalid_score_lexeme"
    try:
        d = Decimal(value)
        if abs(d) >= Decimal("1000000000000") or d != d.quantize(Decimal("0.000001")):
            return "score_outside_native_decimal"
    except InvalidOperation:
        return "invalid_score_lexeme"
    return None


def plan(db, ev, quiz_plan):
    participants = [(r[0],r[1],r[3]) for r in ev["participant_candidates"]]
    evidence = {(r[0],r[1]):r for r in ev["participant_evidence"]}
    quarantine = {(r[0],r[1]):r for r in ev["evidence_quarantine"]}
    if evidence.keys() & quarantine.keys():
        raise intake.IntakeError("overlapping evaluation evidence")
    counts, issues = {}, Counter()
    results, criterion_rows, scale_rows, ledger = [], [], [], []
    seen = set()
    blank_attitude_zero = 0

    def record(table, ordinal, key, row, disposition, reasons, review, target):
        counts[table][disposition] += 1
        issues.update(table+":"+x for x in reasons+review)
        ledger.append((table,ordinal,key,intake.digest(row),disposition,
                       intake.canonical(reasons),intake.canonical(review),target))

    for table, kind in KINDS.items():
        rows = catalog.records(db,table)
        counts[table] = {"source":len(rows),"prepared":0,"quarantined":0}
        for ordinal,key,row in rows:
            ref = (table,ordinal)
            seen.add(ref)
            dh = intake.digest(row)
            linked = evidence.get(ref)
            blocked = quarantine.get(ref)
            if (linked is None)==(blocked is None):
                raise intake.IntakeError("missing evaluation evidence")
            entry = linked if linked is not None else blocked
            if entry[2]!=key or entry[3]!=dh:
                raise intake.IntakeError("evaluation evidence mismatch")
            reasons = [] if linked is not None else json.loads(blocked[4])
            review = ["historical_completion_unverified","chronology_unverified"]
            score = row.get("score")
            percent = row.get("percentage") if kind=="knowledge" else None
            problem = score_issue(score,kind=="performance")
            if problem:
                review.append(problem)
            if kind=="knowledge":
                problem = score_issue(percent)
                if problem:
                    review.append("percentage:"+problem)
                review.extend(["exam_version_unverified","question_snapshot_unverified"])
            if kind=="attitude":
                review.extend(["historical_template_unverified","reviewer_unverified"])
                if row.get("a_value") in (None,"") and score_issue(score) is None and Decimal(score)==0:
                    blank_attitude_zero += 1
                    review.append("blank_answers_zero_score")
            if kind=="performance":
                review.append("recorded_actor_unverified")
            rid = None
            if not reasons:
                rid = len(results)+1
                # Do not assign native revisions, attempts, timestamps or template IDs.
                # Keep entire redacted source payload as inert JSON and exact score strings as TEXT.
                results.append((rid,table,ordinal,key,linked[4],linked[5],linked[6],kind,
                                score,percent,row.get("status"),"legacy_archived",
                                intake.canonical(row),dh))
            record(table,ordinal,key,row,"quarantined" if reasons else "prepared",reasons,review,rid)
    if seen != evidence.keys() | quarantine.keys():
        raise intake.IntakeError("unexpected evaluation evidence")

    rows = catalog.records(db,CRITERIA)
    counts[CRITERIA] = {"source":len(rows),"prepared":0,"quarantined":0}
    keys = Counter(k for _,k,_ in rows)
    for ordinal,key,row in rows:
        reasons = []
        review = ["scale_semantics_unapproved","historical_template_unverified"]
        if key is None or keys[key]!=1:
            reasons.append("invalid_or_duplicate_criterion_key")
        if not quiz.text_ok(row.get("question"),16000):
            reasons.append("invalid_criterion_prompt")
        try:
            scale = quiz.parse(row.get("q_value"))
            if not isinstance(scale,dict) or not scale or len(scale)>50:
                raise ValueError()
            if not all(isinstance(k,str) and k.strip() and type(v) in (str,int) and
                       score_issue(str(v),True) is None for k,v in scale.items()):
                raise ValueError()
        except (ValueError,RecursionError):
            scale = {}
            reasons.append("invalid_scale_shape")
        cid = None
        if not reasons:
            cid = len(criterion_rows)+1
            criterion_rows.append((cid,key,ordinal,row["question"],row["q_value"],
                                   row.get("status"),"draft",None,None))
            # preserve explicit source keys and values only; no invented labels/weights
            for k,v in scale.items():
                scale_rows.append((cid,k,str(v)))
        record(CRITERIA,ordinal,key,row,"quarantined" if reasons else "prepared",reasons,review,cid)
    by_kind = Counter(r[7] for r in results)
    report = {"version":VERSION,"tables":counts,"results_prepared":len(results),
              "results_quarantined":sum(counts[t]["quarantined"] for t in KINDS),
              "prepared_by_kind":dict(by_kind),"criteria_prepared":len(criterion_rows),
              "scale_entries_prepared":len(scale_rows),"blank_attitude_zero_source":blank_attitude_zero,
              "issues":dict(issues),"scoring_policy_approved":False,
              "scores_recalculated":0,"operational_rows_loaded":0,"release_ready":False}
    return {"manifest":[(VERSION,catalog.source_digest(db),intake.digest(ev),
                         intake.digest(quiz_plan),intake.canonical(report))],
            "participant_crosswalk":participants,"result_candidates":results,
            "criterion_candidates":criterion_rows,"scale_candidates":scale_rows,
            "source_ledger":ledger},report


SCHEMA = """
CREATE TABLE manifest(version TEXT, source_digest TEXT, evaluation_digest TEXT, quiz_digest TEXT, report TEXT);
CREATE TABLE participant_crosswalk(id INTEGER PRIMARY KEY, cycle_id INTEGER NOT NULL,
 employee_id INTEGER NOT NULL, UNIQUE(id,cycle_id,employee_id), UNIQUE(cycle_id,employee_id));
CREATE TABLE result_candidates(id INTEGER PRIMARY KEY, source_table TEXT NOT NULL,
 source_ordinal INTEGER NOT NULL, source_key TEXT, participant_id INTEGER NOT NULL,
 cycle_id INTEGER NOT NULL, employee_id INTEGER NOT NULL,
 kind TEXT CHECK(kind IN ('knowledge','attitude','performance')),
 source_score TEXT, source_percentage TEXT, source_status TEXT,
 state TEXT NOT NULL CHECK(state='legacy_archived'), payload TEXT NOT NULL, payload_digest TEXT NOT NULL,
 UNIQUE(source_table,source_ordinal),
 FOREIGN KEY(participant_id,cycle_id,employee_id) REFERENCES participant_crosswalk(id,cycle_id,employee_id));
CREATE TABLE criterion_candidates(id INTEGER PRIMARY KEY, legacy_id TEXT UNIQUE NOT NULL,
 source_ordinal INTEGER UNIQUE NOT NULL,prompt TEXT NOT NULL,source_scale TEXT NOT NULL,
 source_status TEXT,state TEXT CHECK(state='draft'),weight TEXT CHECK(weight IS NULL),
 max_points TEXT CHECK(max_points IS NULL));
CREATE TABLE scale_candidates(criterion_id INTEGER REFERENCES criterion_candidates(id),
 source_key TEXT NOT NULL,source_value TEXT NOT NULL,PRIMARY KEY(criterion_id,source_key));
CREATE TABLE source_ledger(source_table TEXT NOT NULL,source_ordinal INTEGER NOT NULL,
 source_key TEXT,payload_digest TEXT NOT NULL,disposition TEXT CHECK(disposition IN ('prepared','quarantined')),
 reasons TEXT,review TEXT,target_id INTEGER,PRIMARY KEY(source_table,source_ordinal));
"""
WIDTHS = {"manifest":5,"participant_crosswalk":3,"result_candidates":14,
          "criterion_candidates":9,"scale_candidates":3,"source_ledger":8}


def verify(db,expected):
    catalog.verify(db,expected)
    if db.execute("PRAGMA foreign_key_check").fetchall():
        raise intake.IntakeError("result preview foreign key failure")
    for score,percentage,payload,dh in db.execute(
            "SELECT source_score,source_percentage,payload,payload_digest FROM result_candidates"):
        row = json.loads(payload)
        if intake.digest(row)!=dh or score!=row.get("score") or percentage!=row.get("percentage"):
            raise intake.IntakeError("source score mismatch")


def run(operation,workspace):
    folder = intake.private_path(workspace,directory=True)
    with closing(catalog.read_only(folder/"local-intake.sqlite")) as db:
        db.execute("BEGIN")
        cats,_ = catalog.plan(db)
        with closing(catalog.read_only(folder/"catalog-preview.sqlite")) as prev:
            prev.execute("BEGIN")
            catalog.verify(prev,cats)
        emp,_ = employees.plan(db,cats)
        with closing(catalog.read_only(folder/"employee-preview.sqlite")) as prev:
            prev.execute("BEGIN")
            employees.verify(prev,emp)
        ev,_ = evaluations.plan(db,emp)
        with closing(catalog.read_only(folder/"evaluation-preview.sqlite")) as prev:
            prev.execute("BEGIN")
            evaluations.verify(prev,ev)
        q,_ = quiz.plan(db,emp,ev)
        with closing(catalog.read_only(folder/"quiz-preview.sqlite")) as prev:
            prev.execute("BEGIN")
            quiz.verify(prev,q)
        expected,report = plan(db,ev,q)
    target=folder/"results-preview.sqlite"
    if operation=="dry-run":
        return report
    if operation=="verify":
        with closing(catalog.read_only(target)) as db:
            db.execute("BEGIN")
            verify(db,expected)
        return report
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("result preview exists; use new workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch=Path(tmp)/"results.sqlite"
        fd=os.open(scratch,os.O_CREAT|os.O_EXCL|os.O_WRONLY,0o600)
        os.close(fd)
        with closing(sqlite3.connect(scratch)) as db:
            db.execute("PRAGMA foreign_keys=ON")
            db.executescript(SCHEMA)
            with db:
                for table,rows in expected.items():
                    db.executemany("INSERT INTO "+table+" VALUES ("+
                                   ",".join("?" for _ in range(WIDTHS[table]))+")",rows)
            verify(db,expected)
        os.link(scratch,target)
    return report


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation",choices=["dry-run","stage","verify"])
    parser.add_argument("--workspace",required=True)
    args=parser.parse_args()
    try:
        print(intake.canonical(run(args.operation,args.workspace)))
    except intake.IntakeError as exc:
        print("Result preview rejected: "+str(exc),file=sys.stderr)
        return 2
    except (OSError,ValueError,sqlite3.Error,RecursionError):
        print("Result preview failed: input, storage or format error",file=sys.stderr)
        return 2
    return 0


if __name__=="__main__":
    sys.exit(main())
