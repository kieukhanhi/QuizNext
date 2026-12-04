"""One-command local staging and conservative native UAT copy. Never deploy."""
import argparse
from collections import Counter
from contextlib import closing
from decimal import Decimal
import datetime
import os
from pathlib import Path
import sqlite3
import sys
import tempfile
import local_sql_intake as intake
import local_catalog as catalog
import local_employees as employees
import local_evaluations as evaluations
import local_quiz as quiz
import local_results as results
import local_passport as passport
import local_reconcile as recon

SOURCE="quiz-legacy-local-uat"
VERSION="local-uat-v1"
STAGES=((catalog,"catalog-preview.sqlite"),(employees,"employee-preview.sqlite"),
        (evaluations,"evaluation-preview.sqlite"),(quiz,"quiz-preview.sqlite"),
        (results,"results-preview.sqlite"),(passport,"passport-support-preview.sqlite"))
ALLOWED_SEED_DATA={"migrations","roles","permissions","role_permissions","users","user_role_grants","audit_logs"}


def prepare(source, workspace, expect_sample=True):
    folder=intake.private_path(workspace,directory=True)
    check=intake.run("dry-run",source)
    if expect_sample:
        recon.require(check["tables"]==recon.SAMPLE,"approved sample counts mismatch")
    if not (folder/"local-intake.sqlite").exists():
        intake.run("stage",source,folder)
    # Existing stages are verified, never overwritten. Verify intake against original before continuing.
    sql,sha=intake.load_file(source)
    with closing(sqlite3.connect(":memory:")) as replay, closing(catalog.read_only(folder/"local-intake.sqlite")) as existing:
        existing.execute("BEGIN")
        intake.intake(sql,replay,sha)
        for query in ("SELECT * FROM intake_manifest","SELECT * FROM intake_rows ORDER BY source_table,ordinal"):
            from itertools import zip_longest
            recon.require(all(a==b for a,b in zip_longest(replay.execute(query),existing.execute(query))),
                          "existing intake differs from source")
    for module,name in STAGES:
        module.run("verify" if (folder/name).exists() else "stage",folder)
    return recon.reconcile(source,folder,expect_sample)


def seed_check(db):
    recon.require(db.execute("PRAGMA integrity_check").fetchall()==[("ok",)],"seed integrity failure")
    recon.require(not db.execute("PRAGMA foreign_key_check").fetchall(),"seed foreign keys")
    recon.require(not db.execute("SELECT name FROM sqlite_master WHERE type='trigger'").fetchall(),"seed triggers forbidden")
    expected={p.stem for p in (intake.ROOT/"database"/"migrations").glob("*.php")}
    actual={r[0] for r in db.execute("SELECT migration FROM migrations")}
    recon.require(expected==actual,"seed must use current migrations")
    for (table,) in db.execute("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"):
        if table not in ALLOWED_SEED_DATA:
            identifier='"'+table.replace('"','""')+'"'
            recon.require(not db.execute("SELECT 1 FROM "+identifier+" LIMIT 1").fetchone(),
                          "seed must be empty except bootstrap identity")
    return seed_identity(db)


def seed_identity(db):
    users=db.execute("SELECT * FROM users").fetchall()
    recon.require(len(users)==1,"seed requires exactly one bootstrap admin")
    admin=db.execute("SELECT id,login FROM users WHERE employee_id IS NULL AND state='active' AND password IS NOT NULL AND length(password)>0 AND password_reset_required=0").fetchall()
    recon.require(len(admin)==1,"seed admin missing")
    grants=db.execute("SELECT g.id FROM user_role_grants g JOIN roles r ON r.id=g.role_id WHERE g.user_id=? AND r.code='system_admin' AND r.state='active' AND g.scope_type='organization' AND g.scope_key='organization:all' AND g.revoked_at IS NULL AND g.valid_until IS NULL",(admin[0][0],)).fetchall()
    recon.require(len(grants)==1 and db.execute("SELECT count(*) FROM user_role_grants").fetchone()[0]==1,
                  "seed requires only bootstrap admin grant")
    return admin[0],users[0],db.execute("SELECT * FROM user_role_grants").fetchall()


def populate(db, bundle, seed_validator=seed_check, final_validator=None):
    report,plans,original,dispositions,sha=bundle
    c,e,v,q,r,p=plans
    admin,old_admin,old_grants=seed_validator(db)
    stamp=datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%d %H:%M:%S")
    counts=Counter()
    mapped=set()
    skipped=Counter()
    key_index={(t,k):n for (t,n),(k,_,_) in original.items() if k is not None}
    def insert(table,fields):
        data={**fields,"created_at":stamp,"updated_at":stamp}
        return db.execute("INSERT INTO "+table+" ("+",".join(data)+") VALUES ("+
                          ",".join("?" for _ in data)+")",tuple(data.values())).lastrowid
    run=insert("migration_runs",{"source_system":SOURCE,"snapshot_digest":sha,
        "mapping_version":VERSION,"state":"rehearsal_partial","started_at":stamp,"finished_at":stamp})
    def link(t,n,target,tid,slot="primary"):
        insert("legacy_id_maps",{"source_system":SOURCE,"source_table":t,"source_key":"ordinal:"+str(n),
            "target_table":target,"target_slot":slot,"target_id":tid,"source_digest":original[t,n][1],"run_id":run})
        mapped.add((t,n))
    def add(t,n,table,fields,slot="primary"):
        tid=insert(table,fields)
        link(t,n,table,tid,slot)
        counts[table]+=1
        return tid
    def ordinal(t,key):
        return key_index[t,key]
    def plain(value,limit=20000):
        return value is None or value=="" or (isinstance(value,str) and len(value)<=limit
                and "\x00" not in value and "<" not in value and ">" not in value)

    groups,positions,people,cycles,versions,participants={},{},{},{},{},{}
    for i,key,code,name,level,state,_ in e["group_candidates"]:
        groups[i]=add("eapp_users_group",ordinal("eapp_users_group",key),"employee_groups",
                      dict(code=code,name=name,level=level,state="inactive"))
    for i,_,code,name,state,_ in e["position_candidates"]:
        positions[i]=insert("positions",dict(code=code,name=name,state="inactive"))
        counts["positions"]+=1
    for i,key,n,code,name,gid,pos,org,location,state,source_status,start,end in e["employee_candidates"]:
        people[i]=add("eapp_users",n,"employees",dict(code=code,full_name=name,group_id=groups[gid],
            position_id=positions.get(pos),location=location,employment_status="inactive",started_on=start,ended_on=end))
    employee_ord={row[0]:row[2] for row in e["employee_candidates"]}
    logins={admin[1].casefold()}
    for eid,login,_,reset in e["account_candidates"]:
        if login.casefold() in logins:
            skipped["login_collision"]+=1
            continue
        add("eapp_users",employee_ord[eid],"users",dict(employee_id=people[eid],login=login,
            password=None,email=None,state="pending",password_reset_required=1,auth_version=1),"account")
        logins.add(login.casefold())
    # Manager links need approved relation semantics/effective date; leave in preview.
    for i,key,n,code,name,state,source_status,start,end in v["cycle_candidates"]:
        cycles[i]=add("eapp_evaluations",n,"evaluation_cycles",dict(code=code,name=name,state="draft"))
        versions[i]=add("eapp_evaluations",n,"cycle_versions",dict(cycle_id=cycles[i],revision=1,
            state="draft",config=intake.canonical({"legacy_preview":True,"policy_approved":False})),"version")
    for pid,cycle,version,eid,group,eligibility,snapshot in v["participant_candidates"]:
        participants[pid]=insert("evaluation_participants",dict(cycle_id=cycles[cycle],
            cycle_version_id=versions[cycle],employee_id=people[eid],group_id=None,
            eligibility_state="unknown",scope_snapshot=snapshot))
        counts["evaluation_participants"]+=1
    for i,key,code,name,source_status,state in q["category_candidates"]:
        add("eapp_quiz_category",ordinal("eapp_quiz_category",key),"question_categories",
            dict(code=code,name=name,state="inactive"))
    # Questions/exams and observed attitude scales intentionally remain in verified previews:
    # native difficulty, duration units, labelled scales and publishing rules are not approved.
    rev=Counter()
    for rid,t,n,key,pid,cycle,eid,kind,score,percent,status,state,payload,dh in r["result_candidates"]:
        if results.score_issue(score,kind=="performance") or (kind=="knowledge" and results.score_issue(percent)):
            skipped["score_review_required"]+=1
            continue
        participant=participants[pid]
        rev[kind,participant]+=1
        sequence=rev[kind,participant]
        db.execute("SAVEPOINT result")
        try:
            if kind=="knowledge":
                attempt=insert("exam_attempts",dict(participant_id=participant,cycle_id=cycles[cycle],
                    attempt_no=sequence,state="legacy_archived",origin="legacy",lock_version=1,
                    legacy_resolution="chronology_and_snapshot_unverified"))
                tid=insert("knowledge_results",dict(attempt_id=attempt,raw_score=score,percentage=percent,
                    origin="legacy",quality="legacy_unverified"))
                actual=db.execute("SELECT raw_score,percentage FROM knowledge_results WHERE id=?",(tid,)).fetchone()
                target="knowledge_results"
                pairs=zip((score,percent),actual)
            elif kind=="attitude":
                target="assessments"
                tid=insert(target,dict(participant_id=participant,revision=sequence,state="legacy_archived",
                    score=score,origin="legacy",lock_version=1))
                pairs=[(score,db.execute("SELECT score FROM assessments WHERE id=?",(tid,)).fetchone()[0])]
            else:
                target="performance_results"
                tid=insert(target,dict(participant_id=participant,revision=sequence,state="legacy_archived",
                    score=score,source_kind="legacy"))
                pairs=[(score,db.execute("SELECT score FROM performance_results WHERE id=?",(tid,)).fetchone()[0])]
            if any((a is None)!=(b is None) or (a is not None and Decimal(a)!=Decimal(str(b))) for a,b in pairs):
                raise intake.IntakeError("sqlite precision loss")
            link(t,n,target,tid)
            if kind=="knowledge":
                link(t,n,"exam_attempts",attempt,"attempt")
                counts["exam_attempts"]+=1
            counts[target]+=1
            db.execute("RELEASE result")
        except (intake.IntakeError,sqlite3.IntegrityError):
            db.execute("ROLLBACK TO result")
            db.execute("RELEASE result")
            mapped.discard((t,n))
            skipped["native_result_precision_or_constraint"]+=1
    tasks,task_versions,periods,submissions={},{},{},{}
    for i,key,code,name,desc,note,flag,actor,state,payload in p["task_candidates"]:
        if not all(plain(x) for x in (name,desc,note)):
            skipped["task_markup_review"]+=1
            continue
        n=ordinal("eapp_passport_quizz",key)
        tasks[i]=add("eapp_passport_quizz",n,"passport_tasks",dict(code=code,name=name,state="draft"))
        task_versions[i]=add("eapp_passport_quizz",n,"passport_task_versions",
            dict(task_id=tasks[i],revision=1,name=name,description=desc,note=note,state="draft"),"observed-version")
    for tid,gid in p["task_group_candidates"]:
        if tid in task_versions:
            insert("passport_task_groups",dict(task_version_id=task_versions[tid],group_id=groups[gid]))
            counts["passport_task_groups"]+=1
    for i,year,period,state in p["period_candidates"]:
        periods[i]=insert("passport_periods",dict(year=int(year),period_no=int(period),
            name="Legacy H&S "+year+"/"+period,state="archived"))
        counts["passport_periods"]+=1
    pt={i:(period,task) for i,period,task in p["period_task_candidates"]}
    snapshots,period_tasks={},{}
    for i,key,uid,ptid,name,comment,completed,created,modified,status,state,payload in p["submission_candidates"]:
        period,task=pt[ptid]
        if task not in tasks or not plain(name,255) or not plain(comment):
            skipped["submission_review"]+=1
            continue
        n=ordinal("eapp_passport_result",key)
        sk=(task,name)
        if sk not in snapshots:
            rev["task_version",task]+=1
            snapshots[sk]=insert("passport_task_versions",dict(task_id=tasks[task],
                revision=rev["task_version",task]+1,name=name,state="retired"))
            counts["passport_task_versions"]+=1
        pk=(period,snapshots[sk])
        if pk not in period_tasks:
            period_tasks[pk]=insert("passport_period_tasks",dict(period_id=periods[period],task_version_id=snapshots[sk]))
            counts["passport_period_tasks"]+=1
        pt_native=period_tasks[pk]
        rev["submission",people[uid],pt_native]+=1
        submissions[i]=add("eapp_passport_result",n,"passport_submissions",dict(employee_id=people[uid],
            period_task_id=pt_native,revision=rev["submission",people[uid],pt_native],task_name=name,
            comment=comment,state="legacy_archived",origin="legacy"))
    for i,key,sid,uid,actor,body,created,payload in p["feedback_candidates"]:
        if sid not in submissions or not plain(body,16000):
            skipped["feedback_review"]+=1
            continue
        add("eapp_passport_feedback",ordinal("eapp_passport_feedback",key),"passport_feedback",
            dict(submission_id=submissions[sid],author_id=None,body=body))
    for i,key,uid,gid,body,created,status,state,payload in p["support_candidates"]:
        if not plain(body,16000):
            skipped["support_markup_review"]+=1
            continue
        add("eapp_users_feedback",ordinal("eapp_users_feedback",key),"support_feedback",
            dict(employee_id=people.get(uid),group_id=groups.get(gid),body=body,state="legacy_archived",
                 sender_snapshot=intake.canonical({"identity_verified":False})))
    for i,key,title,body,video,audience,created,state,payload in p["help_candidates"]:
        if not plain(title,255) or not plain(body):
            skipped["help_markup_review"]+=1
            continue
        add("eapp_help",ordinal("eapp_help",key),"help_articles",dict(title=title,body=body,state="draft"))
    # Archive pointer for EVERY source row, including quarantine and mapped rows.
    for (t,n),(key,dh,payload) in original.items():
        reason="source_quarantined" if dispositions[t,n]=="quarantined" else (
            "native_projected" if (t,n) in mapped else "native_deferred")
        insert("legacy_archives",dict(run_id=run,source_table=t,source_key="ordinal:"+str(n),
            source_digest=dh,protected_ref="local-intake:"+t+":"+str(n),reason_code=reason,state="review_required"))
    per_table={t:dict(source=stat["source"],native_projected=0,archive_only=0) for t,stat in report["tables"].items()}
    for t,n in original:
        per_table[t]["native_projected" if (t,n) in mapped else "archive_only"]+=1
    summary={"version":VERSION,"source_rows":len(original),"source_tables":len(per_table),
        "native_projected_source_rows":len(mapped),"archive_only_source_rows":len(original)-len(mapped),
        "tables":per_table,"native_table_inserts":dict(counts),"native_review_flags":dict(skipped),
        "archive_references":len(original),"staging_reconciled":True,"admin_preserved":True,
        "manager_effective_dates_approved":False,"difficulty_mapping_approved":False,
        "scoring_policy_approved":False,"native_import_partial":True,"release_ready":False}
    db.execute("UPDATE migration_runs SET stats=? WHERE id=?",(intake.canonical(summary),run))
    recon.require(db.execute("SELECT * FROM users WHERE id=?",(admin[0],)).fetchone()==old_admin,"admin changed")
    recon.require(db.execute("SELECT * FROM user_role_grants").fetchall()==old_grants,"grants changed")
    recon.require(not db.execute("SELECT 1 FROM users WHERE id<>? AND (state<>'pending' OR password IS NOT NULL OR email IS NOT NULL OR password_reset_required<>1)",(admin[0],)).fetchone(),"unsafe imported identity")
    recon.require(db.execute("SELECT count(*) FROM legacy_archives").fetchone()[0]==len(original),"archive coverage mismatch")
    for table in ("notifications","notification_deliveries","outbox_events","employee_manager_links","org_units"):
        recon.require(not db.execute("SELECT 1 FROM "+table+" LIMIT 1").fetchone(),"unexpected side effect")
    if final_validator is None:
        recon.require(not db.execute("PRAGMA foreign_key_check").fetchall(),"native foreign keys")
        recon.require(db.execute("PRAGMA integrity_check").fetchall()==[("ok",)],"native integrity failure")
    else:
        final_validator(db)
    return summary


def build(source,workspace,seed,expect_sample=True):
    folder=intake.private_path(workspace,directory=True)
    seed=intake.plain_path(seed)
    # Accept only a private, separately copied admin-only seed, never a live webroot DB.
    recon.require(seed.suffix.lower()==".sqlite" and seed.parent==folder and seed.name=="admin-seed.sqlite",
                  "seed must be private workspace/admin-seed.sqlite")
    recon.require(not any(Path(str(seed)+s).exists() for s in ("-wal","-shm","-journal")),
                  "seed must be a closed SQLite copy")
    target=folder/"quiznext-uat.sqlite"
    recon.require(not target.exists() and not target.is_symlink(),"UAT output already exists")
    bundle=recon.reconcile(source,folder,expect_sample,True)
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch=Path(tmp)/"native.sqlite"
        fd=os.open(scratch,os.O_CREAT|os.O_EXCL|os.O_WRONLY,0o600)
        os.close(fd)
        with closing(catalog.read_only(seed)) as old, closing(sqlite3.connect(scratch)) as db:
            old.execute("BEGIN")
            seed_check(old)
            old.backup(db)
            db.execute("PRAGMA foreign_keys=ON")
            with db:
                summary=populate(db,bundle)
        os.link(scratch,target)
    return summary


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation",choices=["prepare","build"])
    parser.add_argument("--source",required=True)
    parser.add_argument("--workspace",required=True)
    parser.add_argument("--ack-local-uat",action="store_true",required=True)
    args=parser.parse_args()
    try:
        if args.operation=="prepare":
            report=prepare(args.source,args.workspace)
            name="reconciliation-report.json"
        else:
            report=build(args.source,args.workspace,Path(args.workspace)/"admin-seed.sqlite")
            name="native-uat-report.json"
        # The report is also printed; don't overwrite an existing report.
        if not (Path(args.workspace)/name).exists():
            recon.write_report(report,args.workspace,name)
        print(intake.canonical(report))
    except (intake.IntakeError,OSError,ValueError,sqlite3.Error,KeyError,TypeError,RecursionError):
        print("Local UAT rejected: check private workspace, source, seed and previous stages",file=sys.stderr)
        return 2
    return 0


if __name__=="__main__":
    sys.exit(main())
