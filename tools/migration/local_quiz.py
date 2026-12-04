"""Local quiz definition preview; never publishes or writes to the application DB."""
import argparse
from collections import Counter
from contextlib import closing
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
import local_sql_intake as intake

VERSION = "local-quiz-v1"
MEDIA = ("question_images", "qvalue_1", "qvalue_2", "qvalue_3", "qvalue_4")


def unique(pairs):
    obj = {}
    for k, v in pairs:
        if k in obj:
            raise ValueError("duplicate JSON key")
        obj[k] = v
    return obj


def parse(value):
    if not isinstance(value, str):
        raise ValueError("not JSON")
    def bad(_):
        raise ValueError("nonfinite JSON number")
    return json.loads(value, object_pairs_hook=unique, parse_constant=bad)


def text_ok(value, limit=100000):
    return isinstance(value, str) and bool(value.strip()) and len(value) <= limit and "\x00" not in value


def numeric(value, allow_zero=False):
    return isinstance(value, str) and bool(re.fullmatch(
        r"(?:0|[1-9][0-9]{0,8})" if allow_zero else r"[1-9][0-9]{0,8}", value))


def plan(db, employee_plan, evaluation_plan):
    groups = [(r[0], r[1]) for r in employee_plan["group_candidates"]]
    cycles = [(r[0], r[1]) for r in evaluation_plan["cycle_candidates"]]
    gid = {key: i for i, key in groups}
    eid = {key: i for i, key in cycles}
    cats, questions, options, exams, exam_groups, rules, ledger = [], [], [], [], [], [], []
    counts = {}
    issues = Counter()

    def rows(table):
        data = catalog.records(db, table)
        counts[table] = {"source":len(data), "prepared":0, "quarantined":0}
        keys = Counter(k for _, k, _ in data)
        for ordinal, key, row in data:
            yield ordinal, key, row, ([] if key is not None and keys[key] == 1 else ["invalid_or_duplicate_key"])

    def record(table, ordinal, key, row, reasons, review, target):
        state = "quarantined" if reasons else "prepared"
        counts[table][state] += 1
        issues.update(table + ":" + x for x in reasons + review)
        ledger.append((table, ordinal, key, intake.digest(row), state,
                       intake.canonical(reasons), intake.canonical(review), target))

    table = "eapp_quiz_category"
    for ordinal, key, row, reasons in rows(table):
        name = catalog.label(row.get("category_name"), 255)
        if name is None:
            reasons.append("invalid_category_name")
        cid = None
        if not reasons:
            cid = len(cats)+1
            cats.append((cid,key,"LEGACY-CAT-"+key,name,row.get("status"),"inactive"))
        record(table,ordinal,key,row,reasons,[],cid)
    cid_map = {r[1]:r[0] for r in cats}

    table = "eapp_quiz_bank"
    for ordinal, key, row, reasons in rows(table):
        review = ["difficulty_mapping_unapproved", "publication_unapproved"]
        cid = cid_map.get(row.get("quiz_cid"))
        group = gid.get(row.get("ugid"))
        if cid is None:
            reasons.append("unresolved_category")
        if row.get("ugid") in (None,"","0"):
            review.append("group_scope_unverified")
        elif group is None:
            reasons.append("unresolved_group")
        if not text_ok(row.get("question")):
            reasons.append("invalid_prompt")
        explanation = row.get("description")
        if explanation not in (None,"") and not text_ok(explanation):
            reasons.append("invalid_explanation")
        level = row.get("level")
        if not numeric(level, True):
            reasons.append("invalid_source_level")
        media = {k:row.get(k) for k in MEDIA}
        if any(v not in (None,"","0") for v in media.values()):
            review.append("media_manifest_required")
        try:
            opts = parse(row.get("q_value"))
            if not isinstance(opts,dict) or set(opts) != set("1234") or not all(text_ok(v) for v in opts.values()):
                raise ValueError()
        except (ValueError, RecursionError):
            opts = {}
            reasons.append("invalid_option_shape")
        answer = row.get("answers")
        if opts and answer not in opts:
            reasons.append("unresolved_correct_option")
        if opts and len({v.strip().casefold() for v in opts.values()}) != 4:
            review.append("duplicate_option_labels")
        if any("<" in v or ">" in v for v in [row.get("question") or "", explanation or "", *opts.values()]):
            review.append("markup_requires_review")
        qid = None
        if not reasons:
            qid = len(questions)+1
            questions.append((qid,key,"LEGACY-Q-"+key,cid,group,level,row["question"],
                              explanation,answer,intake.canonical(media),row.get("status"),"draft"))
            for option in sorted(opts):
                options.append((qid,option,opts[option],int(option==answer)))
        record(table,ordinal,key,row,reasons,review,qid)

    table = "eapp_quiz_exam"
    for ordinal,key,row,reasons in rows(table):
        review = ["difficulty_mapping_unapproved","window_timezone_unverified",
                  "duration_unit_unapproved","publication_unapproved","group_policy_unverified"]
        cycle = eid.get(row.get("eid"))
        if cycle is None:
            reasons.append("unresolved_cycle")
        if not text_ok(row.get("quizze_name"),255):
            reasons.append("invalid_exam_name")
        duration = row.get("quizze_time")
        if not numeric(duration):
            reasons.append("invalid_duration")
        group_keys = []
        raw_groups = row.get("gid")
        if raw_groups in (None,"","0"):
            review.append("group_scope_unverified")
        else:
            group_keys = [x.strip() for x in raw_groups.split(",")]
            if any(x not in gid for x in group_keys):
                reasons.append("unresolved_exam_group")
            if len(set(group_keys)) != len(group_keys):
                reasons.append("duplicate_exam_group")
        parsed_rules = []
        try:
            raw_rules = parse(row.get("quizze_cate"))
            if not isinstance(raw_rules,list) or not raw_rules:
                raise ValueError()
            for item in raw_rules:
                if not isinstance(item,dict) or set(item) != {"chude","level","question"}:
                    raise ValueError()
                vals = [item[k] for k in ("chude","level","question")]
                if any(type(v) not in (str,int) for v in vals):
                    raise ValueError()
                category, level, count = map(str, vals)
                if not numeric(level,True) or not numeric(count):
                    raise ValueError()
                target_cat = cid_map.get(category)
                if target_cat is None:
                    reasons.append("unresolved_rule_category")
                parsed_rules.append((target_cat,level,count))
            pairs = [(r[0],r[1]) for r in parsed_rules]
            if len(set(pairs)) != len(pairs):
                reasons.append("duplicate_exam_rule")
        except (ValueError, RecursionError):
            reasons.append("invalid_exam_rule_shape")
        xid = None
        if not reasons:
            xid = len(exams)+1
            exams.append((xid,key,"LEGACY-EXAM-"+key,cycle,row["quizze_name"],row.get("description"),
                          duration,row.get("start_day"),row.get("end_day"),raw_groups,
                          row.get("quizze_cate"),row.get("status"),"draft"))
            exam_groups.extend((xid,gid[g]) for g in group_keys)
            rules.extend((xid,i,cat,level,count) for i,(cat,level,count) in enumerate(parsed_rules,1))
        record(table,ordinal,key,row,reasons,review,xid)

    report = {"version":VERSION,"tables":counts,"categories_prepared":len(cats),
              "questions_prepared":len(questions),"options_prepared":len(options),
              "exams_prepared":len(exams),"exam_groups_prepared":len(exam_groups),
              "exam_rules_prepared":len(rules),"source_levels":dict(Counter(r[5] for r in questions)),
              "issues":dict(issues),"difficulty_mapping_approved":False,
              "scoring_policy_approved":False,"operational_rows_loaded":0,"release_ready":False}
    return {"manifest":[(VERSION,catalog.source_digest(db),intake.digest(employee_plan),
                         intake.digest(evaluation_plan),intake.canonical(report))],
            "group_crosswalk":groups,"cycle_crosswalk":cycles,"category_candidates":cats,
            "question_candidates":questions,"option_candidates":options,"exam_candidates":exams,
            "exam_group_candidates":exam_groups,"exam_rule_candidates":rules,
            "source_ledger":ledger},report


SCHEMA = """
CREATE TABLE manifest(version TEXT, source_digest TEXT, employee_digest TEXT, evaluation_digest TEXT, report TEXT);
CREATE TABLE group_crosswalk(id INTEGER PRIMARY KEY, legacy_gid TEXT UNIQUE NOT NULL);
CREATE TABLE cycle_crosswalk(id INTEGER PRIMARY KEY, legacy_eid TEXT UNIQUE NOT NULL);
CREATE TABLE category_candidates(id INTEGER PRIMARY KEY, legacy_cid TEXT UNIQUE, code TEXT UNIQUE,
 name TEXT, source_status TEXT, state TEXT CHECK(state='inactive'));
CREATE TABLE question_candidates(id INTEGER PRIMARY KEY, legacy_id TEXT UNIQUE, code TEXT UNIQUE,
 category_id INTEGER NOT NULL REFERENCES category_candidates(id), group_id INTEGER REFERENCES group_crosswalk(id),
 source_level TEXT NOT NULL, prompt TEXT NOT NULL, explanation TEXT, source_answer TEXT,
 media_json TEXT, source_status TEXT, state TEXT CHECK(state='draft'));
CREATE TABLE option_candidates(question_id INTEGER REFERENCES question_candidates(id),
 source_key TEXT NOT NULL, label TEXT NOT NULL, is_correct INTEGER CHECK(is_correct IN (0,1)),
 PRIMARY KEY(question_id,source_key));
CREATE TABLE exam_candidates(id INTEGER PRIMARY KEY, legacy_id TEXT UNIQUE, code TEXT UNIQUE,
 cycle_id INTEGER NOT NULL REFERENCES cycle_crosswalk(id), name TEXT NOT NULL, description TEXT,
 source_duration TEXT NOT NULL, source_start TEXT, source_end TEXT, source_groups TEXT,
 source_rules TEXT, source_status TEXT, state TEXT CHECK(state='draft'));
CREATE TABLE exam_group_candidates(exam_id INTEGER REFERENCES exam_candidates(id),
 group_id INTEGER REFERENCES group_crosswalk(id), PRIMARY KEY(exam_id,group_id));
CREATE TABLE exam_rule_candidates(exam_id INTEGER REFERENCES exam_candidates(id),
 ordinal INTEGER, category_id INTEGER NOT NULL REFERENCES category_candidates(id),
 source_level TEXT NOT NULL, source_count TEXT NOT NULL, PRIMARY KEY(exam_id,ordinal),
 UNIQUE(exam_id,category_id,source_level));
CREATE TABLE source_ledger(source_table TEXT NOT NULL, source_ordinal INTEGER NOT NULL,
 source_key TEXT, payload_digest TEXT NOT NULL, disposition TEXT CHECK(disposition IN ('prepared','quarantined')),
 reasons TEXT, review TEXT, target_id INTEGER, PRIMARY KEY(source_table,source_ordinal));
"""
WIDTHS = {"manifest":5,"group_crosswalk":2,"cycle_crosswalk":2,"category_candidates":6,
          "question_candidates":12,"option_candidates":4,"exam_candidates":13,
          "exam_group_candidates":2,"exam_rule_candidates":5,"source_ledger":8}


def verify(db, expected):
    catalog.verify(db,expected)
    if db.execute("PRAGMA foreign_key_check").fetchall():
        raise intake.IntakeError("quiz preview foreign key failure")


def run(operation, workspace):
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
        expected,report = plan(db,emp,ev)
    target=folder/"quiz-preview.sqlite"
    if operation=="dry-run":
        return report
    if operation=="verify":
        with closing(catalog.read_only(target)) as db:
            db.execute("BEGIN")
            verify(db,expected)
        return report
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("quiz preview exists; use new workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch=Path(tmp)/"quiz.sqlite"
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
        print("Quiz preview rejected: "+str(exc),file=sys.stderr)
        return 2
    except (OSError,ValueError,sqlite3.Error,RecursionError):
        print("Quiz preview failed: input, storage or format error",file=sys.stderr)
        return 2
    return 0


if __name__=="__main__":
    sys.exit(main())
