"""Prepare Passport, support and help history in private staging only."""
import argparse
from collections import Counter, defaultdict
from contextlib import closing
import os
from pathlib import Path
import sqlite3
import sys
import tempfile

import local_catalog as catalog
import local_employees as employees
import local_evaluations as evaluations
import local_quiz as quiz
import local_results as results
import local_sql_intake as intake

VERSION = "local-passport-support-v1"


def plan(db, emp, result_plan):
    group_rows = [(r[0],r[1]) for r in emp["group_candidates"]]
    employee_rows = [(r[0],r[1]) for r in emp["employee_candidates"]]
    groups = {k:i for i,k in group_rows}
    people = {k:i for i,k in employee_rows}
    codes = defaultdict(list)
    for _,key,row in catalog.records(db,"eapp_users"):
        if row.get("code"):
            codes[row["code"]].append(key)
    tasks, task_groups, periods, period_tasks = [], [], [], []
    submissions, feedback, support, help_rows, archives, ledger = [], [], [], [], [], []
    counts, issues = {}, Counter()

    def rows(table):
        data = catalog.records(db,table)
        counts[table] = {"source":len(data),"prepared":0,"archived":0,"quarantined":0}
        keys = Counter(k for _,k,_ in data)
        for ordinal,key,row in data:
            reasons = [] if key is not None and keys[key]==1 else ["invalid_or_duplicate_key"]
            yield ordinal,key,row,reasons

    def record(table,ordinal,key,row,reasons,review,target,archive=False):
        state = "quarantined" if reasons else ("archived" if archive else "prepared")
        counts[table][state] += 1
        issues.update(table+":"+reason for reason in reasons+review)
        ledger.append((table,ordinal,key,intake.digest(row),state,
                       intake.canonical(reasons),intake.canonical(review),target))

    def actor(value,review):
        if value in (None,"","0"):
            review.append("actor_unverified")
            return None
        target = people.get(value)
        if target is None:
            review.append("unresolved_actor")
        # Historical employee reference, never a native user or permission.
        return target

    table = "eapp_passport_quizz"
    for ordinal,key,row,reasons in rows(table):
        review = ["publication_unapproved","feedback_policy_unapproved"]
        name = row.get("name")
        if not quiz.text_ok(name,255):
            reasons.append("invalid_task_name")
        admin = actor(row.get("admin_id"),review)
        gids = []
        try:
            values = quiz.parse(row.get("gid"))
            if not isinstance(values,list) or not values:
                raise ValueError()
            if any(type(x) not in (str,int) for x in values):
                raise ValueError()
            raw = [str(x) for x in values]
            if len(set(raw))!=len(raw) or any(x not in groups for x in raw):
                raise ValueError()
            gids = [groups[x] for x in raw]
        except (ValueError,RecursionError):
            reasons.append("invalid_or_unresolved_task_groups")
        tid = None
        if not reasons:
            tid = len(tasks)+1
            tasks.append((tid,key,"LEGACY-HS-"+key,name,row.get("description"),
                          row.get("note"),row.get("feedback"),admin,"draft",
                          intake.canonical(row)))
            task_groups.extend((tid,g) for g in gids)
        record(table,ordinal,key,row,reasons,review,tid)

    task_map = {r[1]:r[0] for r in tasks}
    period_map, pt_map, submission_map = {}, {}, {}
    table = "eapp_passport_result"
    for ordinal,key,row,reasons in rows(table):
        review = ["completion_unverified","chronology_unverified","historical_task_version_unverified"]
        uid = people.get(row.get("uid"))
        tid = task_map.get(row.get("pid"))
        if uid is None:
            reasons.append("unresolved_employee")
        if tid is None:
            reasons.append("unresolved_task")
        year, number = row.get("year"),row.get("time")
        # Explicit observed legacy half-year numbers only; no period dates invented.
        if not quiz.numeric(year) or not 1<=int(year)<=9999 or number not in ("1","2"):
            reasons.append("invalid_or_unapproved_period")
        if not quiz.text_ok(row.get("taskname"),255):
            reasons.append("invalid_task_snapshot")
        sid = None
        if not reasons:
            pair = (year,number)
            if pair not in period_map:
                period_map[pair] = len(periods)+1
                periods.append((period_map[pair],year,number,"archived"))
            period = period_map[pair]
            pt = (period,tid)
            if pt not in pt_map:
                pt_map[pt] = len(period_tasks)+1
                period_tasks.append((pt_map[pt],period,tid))
            sid = len(submissions)+1
            submissions.append((sid,key,uid,pt_map[pt],row["taskname"],row.get("comment"),
                                row.get("datecomplete"),row.get("created"),row.get("modify"),
                                row.get("status"),"legacy_archived",intake.canonical(row)))
            submission_map[key]=(sid,uid)
        record(table,ordinal,key,row,reasons,review,sid,archive=True)

    table = "eapp_passport_feedback"
    for ordinal,key,row,reasons in rows(table):
        review = ["author_unverified","chronology_unverified"]
        submission = submission_map.get(row.get("rid"))
        owner = people.get(row.get("uid"))
        if submission is None:
            reasons.append("unresolved_submission")
        if owner is None:
            reasons.append("unresolved_owner")
        if submission is not None and owner is not None and submission[1]!=owner:
            reasons.append("submission_owner_mismatch")
        if not quiz.text_ok(row.get("feedback"),100000):
            reasons.append("invalid_feedback_body")
        admin = actor(row.get("admin_id"),review)
        fid = None
        if not reasons:
            fid = len(feedback)+1
            feedback.append((fid,key,submission[0],owner,admin,row["feedback"],
                             row.get("created"),intake.canonical(row)))
        record(table,ordinal,key,row,reasons,review,fid,archive=True)

    table = "eapp_users_feedback"
    for ordinal,key,row,reasons in rows(table):
        review = ["sender_unverified","chronology_unverified"]
        matches = codes.get(row.get("code"),[])
        uid = people.get(matches[0]) if len(matches)==1 else None
        gid = groups.get(row.get("gid"))
        if uid is None:
            review.append("unresolved_sender")
        if gid is None:
            review.append("unresolved_or_unspecified_group")
        if not quiz.text_ok(row.get("note"),100000):
            reasons.append("invalid_support_body")
        fid = None
        if not reasons:
            fid = len(support)+1
            support.append((fid,key,uid,gid,row["note"],row.get("add_date"),
                            row.get("status"),"legacy_archived",intake.canonical(row)))
        record(table,ordinal,key,row,reasons,review,fid,archive=True)

    table = "eapp_help"
    for ordinal,key,row,reasons in rows(table):
        review = ["audience_mapping_unapproved","publication_unapproved"]
        if row.get("video") not in (None,"","0"):
            review.append("media_manifest_required")
        if not quiz.text_ok(row.get("title"),255):
            reasons.append("invalid_help_title")
        hid = None
        if not reasons:
            hid = len(help_rows)+1
            help_rows.append((hid,key,row["title"],row.get("note"),row.get("video"),
                              row.get("gid"),row.get("add_date"),"draft",intake.canonical(row)))
        record(table,ordinal,key,row,reasons,review,hid)

    table = "eapp_article"
    for ordinal,key,row,reasons in rows(table):
        aid = None
        if not reasons:
            aid = len(archives)+1
            archives.append((aid,key,ordinal,intake.canonical(row),"legacy_archived"))
        record(table,ordinal,key,row,reasons,["article_archive_only"],aid,archive=True)

    report = {"version":VERSION,"tables":counts,"source_rows":sum(x["source"] for x in counts.values()),
              "tasks_prepared":len(tasks),"task_group_links":len(task_groups),
              "periods_observed":len(periods),"period_task_links":len(period_tasks),
              "submissions_archived":len(submissions),"passport_feedback_archived":len(feedback),
              "support_archived":len(support),"support_without_employee":sum(r[2] is None for r in support),
              "help_prepared":len(help_rows),"articles_archived":len(archives),
              "issues":dict(issues),"notifications_created":0,"emails_sent":0,
              "operational_rows_loaded":0,"release_ready":False}
    return {"manifest":[(VERSION,catalog.source_digest(db),intake.digest(emp),
                         intake.digest(result_plan),intake.canonical(report))],
            "group_crosswalk":group_rows,"employee_crosswalk":employee_rows,
            "task_candidates":tasks,"task_group_candidates":task_groups,
            "period_candidates":periods,"period_task_candidates":period_tasks,
            "submission_candidates":submissions,"feedback_candidates":feedback,
            "support_candidates":support,"help_candidates":help_rows,
            "article_archives":archives,"source_ledger":ledger},report


SCHEMA = """
CREATE TABLE manifest(version TEXT,source_digest TEXT,employee_digest TEXT,result_digest TEXT,report TEXT);
CREATE TABLE group_crosswalk(id INTEGER PRIMARY KEY,legacy_gid TEXT UNIQUE NOT NULL);
CREATE TABLE employee_crosswalk(id INTEGER PRIMARY KEY,legacy_uid TEXT UNIQUE NOT NULL);
CREATE TABLE task_candidates(id INTEGER PRIMARY KEY,legacy_id TEXT UNIQUE NOT NULL,code TEXT UNIQUE NOT NULL,
 name TEXT NOT NULL,description TEXT,note TEXT,source_feedback TEXT,
 observed_admin_employee_id INTEGER REFERENCES employee_crosswalk(id),
 state TEXT CHECK(state='draft'),payload TEXT NOT NULL);
CREATE TABLE task_group_candidates(task_id INTEGER REFERENCES task_candidates(id),
 group_id INTEGER REFERENCES group_crosswalk(id),PRIMARY KEY(task_id,group_id));
CREATE TABLE period_candidates(id INTEGER PRIMARY KEY,source_year TEXT NOT NULL,source_period TEXT NOT NULL,
 state TEXT CHECK(state='archived'),UNIQUE(source_year,source_period));
CREATE TABLE period_task_candidates(id INTEGER PRIMARY KEY,period_id INTEGER REFERENCES period_candidates(id),
 task_id INTEGER REFERENCES task_candidates(id),UNIQUE(period_id,task_id));
CREATE TABLE submission_candidates(id INTEGER PRIMARY KEY,legacy_id TEXT UNIQUE NOT NULL,
 employee_id INTEGER NOT NULL REFERENCES employee_crosswalk(id),
 period_task_id INTEGER NOT NULL REFERENCES period_task_candidates(id),
 task_name TEXT NOT NULL,comment TEXT,source_completed_on TEXT,source_created TEXT,source_modified TEXT,
 source_status TEXT,state TEXT CHECK(state='legacy_archived'),payload TEXT NOT NULL,UNIQUE(id,employee_id));
CREATE TABLE feedback_candidates(id INTEGER PRIMARY KEY,legacy_id TEXT UNIQUE NOT NULL,
 submission_id INTEGER NOT NULL,owner_employee_id INTEGER NOT NULL,
 observed_admin_employee_id INTEGER REFERENCES employee_crosswalk(id),
 body TEXT NOT NULL,source_created TEXT,payload TEXT NOT NULL,
 FOREIGN KEY(submission_id,owner_employee_id) REFERENCES submission_candidates(id,employee_id));
CREATE TABLE support_candidates(id INTEGER PRIMARY KEY,legacy_id TEXT UNIQUE NOT NULL,
 employee_id INTEGER REFERENCES employee_crosswalk(id),group_id INTEGER REFERENCES group_crosswalk(id),
 body TEXT NOT NULL,source_created TEXT,source_status TEXT,state TEXT CHECK(state='legacy_archived'),payload TEXT NOT NULL);
CREATE TABLE help_candidates(id INTEGER PRIMARY KEY,legacy_id TEXT UNIQUE NOT NULL,
 title TEXT NOT NULL,body TEXT,source_video TEXT,source_audience TEXT,source_created TEXT,
 state TEXT CHECK(state='draft'),payload TEXT NOT NULL);
CREATE TABLE article_archives(id INTEGER PRIMARY KEY,legacy_id TEXT,source_ordinal INTEGER UNIQUE NOT NULL,
 payload TEXT NOT NULL,state TEXT CHECK(state='legacy_archived'));
CREATE TABLE source_ledger(source_table TEXT NOT NULL,source_ordinal INTEGER NOT NULL,source_key TEXT,
 payload_digest TEXT NOT NULL,disposition TEXT CHECK(disposition IN ('prepared','archived','quarantined')),
 reasons TEXT,review TEXT,target_id INTEGER,PRIMARY KEY(source_table,source_ordinal));
"""
WIDTHS = {"manifest":5,"group_crosswalk":2,"employee_crosswalk":2,"task_candidates":10,
          "task_group_candidates":2,"period_candidates":4,"period_task_candidates":3,
          "submission_candidates":12,"feedback_candidates":8,"support_candidates":9,
          "help_candidates":9,"article_archives":5,"source_ledger":8}


def verify(db,expected):
    catalog.verify(db,expected)
    if db.execute("PRAGMA foreign_key_check").fetchall():
        raise intake.IntakeError("passport preview foreign key failure")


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
        r,_ = results.plan(db,ev,q)
        with closing(catalog.read_only(folder/"results-preview.sqlite")) as prev:
            prev.execute("BEGIN")
            results.verify(prev,r)
        expected,report = plan(db,emp,r)
    target=folder/"passport-support-preview.sqlite"
    if operation=="dry-run":
        return report
    if operation=="verify":
        with closing(catalog.read_only(target)) as db:
            db.execute("BEGIN")
            verify(db,expected)
        return report
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("passport preview exists; use new workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch=Path(tmp)/"passport.sqlite"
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
        print("Passport preview rejected: "+str(exc),file=sys.stderr)
        return 2
    except (OSError,ValueError,sqlite3.Error,RecursionError):
        print("Passport preview failed: input, storage or format error",file=sys.stderr)
        return 2
    return 0


if __name__=="__main__":
    sys.exit(main())
