"""Reconcile the original dump against every local preview, without app writes."""
import argparse
from collections import Counter
from contextlib import closing
from itertools import zip_longest
import json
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

SAMPLE = {"eapp_users_group":19,"eapp_users":702,"eapp_evaluations":4,
          "eapp_quiz_category":17,"eapp_quiz_bank":208,"eapp_quiz_exam":9,
          "eapp_quiz_result":624,"eapp_quiz_result_log":46,"eapp_attitude_criterias":8,
          "eapp_attitude_results":2060,"eapp_sale_performances":651,
          "eapp_passport_quizz":7,"eapp_passport_result":5,"eapp_passport_feedback":6,
          "eapp_users_feedback":43,"eapp_help":10,"eapp_article":0}


def require(ok, message):
    if not ok:
        raise intake.IntakeError(message)


def checked(folder, name, verify, plan):
    with closing(catalog.read_only(folder/name)) as db:
        db.execute("BEGIN")
        verify(db,plan)
        require(not db.execute("PRAGMA foreign_key_check").fetchall(),"foreign key failure")


def reconcile(source, workspace, expect_sample=False, include_plans=False):
    folder=intake.private_path(workspace,directory=True)
    sql,sha=intake.load_file(source)
    with closing(sqlite3.connect(":memory:")) as replay, closing(catalog.read_only(folder/"local-intake.sqlite")) as db:
        db.execute("BEGIN")
        baseline=intake.intake(sql,replay,sha)
        if expect_sample:
            require(baseline["tables"]==SAMPLE,"approved sample counts mismatch")
        intake.verify(db)
        for query in ("SELECT * FROM intake_manifest","SELECT * FROM intake_rows ORDER BY source_table,ordinal"):
            require(all(a==b for a,b in zip_longest(replay.execute(query),db.execute(query))),
                    "original SQL and intake mismatch")
        require(not db.execute("PRAGMA foreign_key_check").fetchall(),"intake foreign key failure")
        c,cr=catalog.plan(db)
        checked(folder,"catalog-preview.sqlite",catalog.verify,c)
        e,er=employees.plan(db,c)
        checked(folder,"employee-preview.sqlite",employees.verify,e)
        v,vr=evaluations.plan(db,e)
        checked(folder,"evaluation-preview.sqlite",evaluations.verify,v)
        q,qr=quiz.plan(db,e,v)
        checked(folder,"quiz-preview.sqlite",quiz.verify,q)
        r,rr=results.plan(db,v,q)
        p,pr=passport.plan(db,e,r)
        checked(folder,"passport-support-preview.sqlite",passport.verify,p)
        with closing(catalog.read_only(folder/"results-preview.sqlite")) as actual:
            actual.execute("BEGIN")
            results.verify(actual,r)
            persisted={(x[0],x[1]):x for x in actual.execute(
                "SELECT source_table,source_ordinal,source_key,source_score,source_percentage,payload_digest FROM result_candidates")}
        original={(t,n):(k,dh,json.loads(payload)) for t,n,k,payload,dh in db.execute(
            "SELECT * FROM intake_rows")}
        dispositions={}
        counts={t:dict(source=baseline["tables"][t],prepared=0,archived=0,quarantined=0) for t in intake.MAP}
        reasons=Counter()
        flags=Counter()

        def mark(t,n,k,dh,state,why=(),review=()):
            ref=(t,n)
            require(ref in original and ref not in dispositions,"missing or duplicate disposition")
            require(original[ref][:2]==(k,dh),"source key/digest mismatch")
            require(state in ("prepared","archived","quarantined"),"invalid disposition")
            require((state=="quarantined")==bool(why),"quarantine reason mismatch")
            dispositions[ref]=state
            counts[t][state]+=1
            reasons.update(t+":"+x for x in why)
            flags.update(t+":"+x for x in review)

        def master(t,n,k,state,why=()):
            require((t,n) in original and original[t,n][0]==k,"master source key mismatch")
            mark(t,n,k,original[t,n][1],state,why)
        group_keys={}
        for n,k,_ in catalog.records(db,"eapp_users_group"):
            group_keys.setdefault(k,[]).append(n)
        for row in c["group_candidates"]:
            ns=group_keys.get(row[0],[])
            require(len(ns)==1,"ambiguous group key")
            master("eapp_users_group",ns[0],row[0],"prepared")
        for n,why in c["group_quarantine"]:
            master("eapp_users_group",n,original["eapp_users_group",n][0],"quarantined",json.loads(why))
        for t,prepared,rejected in (("eapp_users",e["employee_candidates"],e["employee_quarantine"]),
                                    ("eapp_evaluations",v["cycle_candidates"],v["cycle_quarantine"])):
            for row in prepared:
                master(t,row[2],row[1],"prepared")
            for n,why in rejected:
                master(t,n,original[t,n][0],"quarantined",json.loads(why))
        for plan in (q,r,p):
            for t,n,k,dh,state,why,review,target in plan["source_ledger"]:
                require((target is None)==(state=="quarantined"),"ledger target mismatch")
                if t in results.KINDS and state=="prepared":
                    state="archived"
                mark(t,n,k,dh,state,json.loads(why),json.loads(review))
        require(set(dispositions)==set(original),"incomplete source coverage")
        score_checks={}
        for t in results.KINDS:
            stat=Counter(source_scores=0,source_percentages=0,archived_scores_verified=0,
                         archived_percentages_verified=0,quarantined_scores_retained=0,
                         quarantined_percentages_retained=0)
            for n,k,row in catalog.records(db,t):
                stat["source_scores"]+=1
                percent=t in ("eapp_quiz_result","eapp_quiz_result_log")
                stat["source_percentages"]+=int(percent)
                issue=results.score_issue(row.get("score"),t=="eapp_sale_performances")
                if issue:
                    stat[issue]+=1
                saved=persisted.pop((t,n),None)
                if dispositions[t,n]=="quarantined":
                    require(saved is None,"quarantined result has archive")
                    stat["quarantined_scores_retained"]+=1
                    stat["quarantined_percentages_retained"]+=int(percent)
                else:
                    require(saved==(t,n,k,row.get("score"),row.get("percentage"),intake.digest(row)),
                            "source score/percentage changed")
                    stat["archived_scores_verified"]+=1
                    stat["archived_percentages_verified"]+=int(percent)
            score_checks[t]=dict(stat)
        require(not persisted,"unexpected archived results")
        for stat in counts.values():
            require(stat["source"]==stat["prepared"]+stat["archived"]+stat["quarantined"],"count mismatch")
    report={"version":"local-reconciliation-v1","staging_reconciled":True,"source_replayed":True,
            "approved_sample_counts_checked":expect_sample,"source_tables":len(counts),
            "source_insert_statements":baseline["insert_statements"],"tables":counts,
            "totals":{k:sum(s[k] for s in counts.values()) for k in ("source","prepared","archived","quarantined")},
            "source_invalid_keys":baseline["invalid_keys"],"source_duplicate_key_excess":baseline["duplicate_key_excess"],
            "source_unresolved_simple_refs":baseline["unresolved_simple_refs"],
            "quarantine_reasons":dict(reasons),"review_flags":dict(flags),"score_checks":score_checks,
            "sqlite_integrity_checked":7,"sqlite_foreign_key_checks":7,"scores_recalculated":0,
            "operational_rows_loaded":0,"native_import_verified":False,"release_ready":False,
            "scoring_policy_approved":False,"organization_mapping_approved":False}
    if include_plans:
        return report,(c,e,v,q,r,p),original,dispositions,sha
    return report


def write_report(report,workspace,name="reconciliation-report.json"):
    folder=intake.private_path(workspace,directory=True)
    target=folder/name
    if target.exists() or target.is_symlink():
        raise intake.IntakeError("report already exists")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        scratch=Path(tmp)/"report.json"
        fd=os.open(scratch,os.O_CREAT|os.O_EXCL|os.O_WRONLY,0o600)
        with os.fdopen(fd,"w",encoding="utf-8",newline="\n") as f:
            json.dump(report,f,ensure_ascii=False,sort_keys=True,indent=2,allow_nan=False)
            f.write("\n")
        os.link(scratch,target)


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source",required=True)
    parser.add_argument("--workspace",required=True)
    parser.add_argument("--expect-sample",action="store_true")
    parser.add_argument("--write-report",action="store_true")
    args=parser.parse_args()
    try:
        report=reconcile(args.source,args.workspace,args.expect_sample)
        if args.write_report:
            write_report(report,args.workspace)
        print(intake.canonical(report))
    except (intake.IntakeError,OSError,ValueError,sqlite3.Error,KeyError,TypeError,RecursionError):
        print("Reconciliation rejected; check source and all seven private stages",file=sys.stderr)
        return 2
    return 0


if __name__=="__main__":
    sys.exit(main())
