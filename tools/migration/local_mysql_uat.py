"""Local-only MySQL 8.4 native UAT projection; no direct execution of legacy SQL."""
import argparse
from contextlib import closing
from getpass import getpass
import os
from pathlib import Path
import re
import sys

import local_sql_intake as intake
import local_reconcile as recon
import local_uat as uat

HOST="127.0.0.1"
PORT=3306
DATABASE="quiznext_uat"
LOCK="quiznext_uat_local_import_v1"


class Result:
    def __init__(self, rows, lastrowid):
        self.rows=rows
        self.lastrowid=lastrowid

    def fetchall(self):
        return self.rows

    def fetchone(self):
        return self.rows[0] if self.rows else None


class Adapter:
    def __init__(self, connection):
        self.connection=connection

    def execute(self, sql, params=()):
        # Only SQL authored by the adapter/validated native projection reaches here.
        # No raw source SQL or identifier interpolation from payloads.
        if sql=="RELEASE result":
            sql="RELEASE SAVEPOINT result"
        with self.connection.cursor(buffered=True) as cursor:
            cursor.execute(sql.replace("?","%s"),params)
            rows=cursor.fetchall() if cursor.with_rows else []
            return Result(rows,cursor.lastrowid)


def guard(db):
    row=db.execute("SELECT DATABASE(),VERSION(),@@SESSION.foreign_key_checks,@@SESSION.sql_mode,@@port").fetchone()
    recon.require(row is not None and row[0]==DATABASE and
                  re.match(r"^8\.4\.",row[1]) is not None and "mariadb" not in row[1].lower()
                  and row[2]==1 and ("STRICT_TRANS_TABLES" in row[3] or "STRICT_ALL_TABLES" in row[3])
                  and row[4]==PORT,"MySQL local target/version/strict-mode guard failed")


def seed_check(db):
    guard(db)
    recon.require(not db.execute("SELECT 1 FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() LIMIT 1").fetchall(),
                  "seed triggers forbidden")
    expected={p.stem for p in (intake.ROOT/"database"/"migrations").glob("*.php")}
    actual={r[0] for r in db.execute("SELECT migration FROM migrations").fetchall()}
    recon.require(actual==expected,"seed must use current migrations")
    tables=db.execute("SELECT TABLE_NAME,TABLE_TYPE,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()").fetchall()
    for name,kind,engine in tables:
        recon.require(re.fullmatch(r"[a-zA-Z0-9_]+",name) is not None and kind=="BASE TABLE" and engine=="InnoDB",
                      "seed must contain only InnoDB base tables")
        if name not in uat.ALLOWED_SEED_DATA:
            recon.require(not db.execute("SELECT 1 FROM "+name+" LIMIT 1").fetchone(),
                          "seed must be empty except bootstrap identity")
    # Lock the only admin before mutation. Server must be stopped by operator;
    # advisory lock serializes this importer, not arbitrary external writers.
    db.execute("SELECT id FROM users FOR UPDATE")
    return uat.seed_identity(db)


def verify_final(db):
    guard(db)
    # All tables checked InnoDB before writes, checks never disabled. Confirm
    # every declared FK with non-null components, independent of write-time checks.
    rows=db.execute("""SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,
        REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME,REFERENCED_TABLE_SCHEMA
        FROM information_schema.KEY_COLUMN_USAGE
        WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME IS NOT NULL
        ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION""").fetchall()
    from collections import defaultdict
    keys=defaultdict(list)
    for table,constraint,col,ref,refcol,schema in rows:
        recon.require(schema==DATABASE and all(re.fullmatch(r"[a-zA-Z0-9_]+",x) for x in (table,col,ref,refcol)),
                      "unexpected FK metadata")
        keys[table,constraint,ref].append((col,refcol))
    for (table,_,ref),cols in keys.items():
        nonnull=" AND ".join("c."+c+" IS NOT NULL" for c,_ in cols)
        match=" AND ".join("p."+p+"=c."+c for c,p in cols)
        recon.require(not db.execute("SELECT 1 FROM "+table+" c WHERE "+nonnull+
                     " AND NOT EXISTS (SELECT 1 FROM "+ref+" p WHERE "+match+") LIMIT 1").fetchone(),
                     "native foreign key reconciliation failed")


def connect(user,password):
    recon.require(user in ("root","quiznext_uat"),"local account not allowed")
    import mysql.connector
    return mysql.connector.connect(host=HOST,port=PORT,database=DATABASE,user=user,password=password,
        charset="utf8mb4",collation="utf8mb4_0900_ai_ci",autocommit=False,connection_timeout=10,
        allow_local_infile=False,raise_on_warnings=True)


def load(source,workspace,user,password,expect_sample=True,dry_run=False):
    folder=intake.private_path(workspace,directory=True)
    bundle=recon.reconcile(source,folder,expect_sample,True)
    with closing(connect(user,password)) as conn:
        db=Adapter(conn)
        guard(db)
        recon.require(db.execute("SELECT GET_LOCK(?,0)",(LOCK,)).fetchone()==(1,),"import lock unavailable")
        try:
            conn.rollback()
            conn.start_transaction(isolation_level="SERIALIZABLE")
            # On any DB error, even an individual constraint failure, roll back
            # the whole transaction. No foreign key disabling, DDL or truncation.
            summary=uat.populate(db,bundle,seed_validator=seed_check,final_validator=verify_final)
            summary["database_engine"]="mysql8.4"
            summary["database_target"]=DATABASE
            summary["dry_run"]=dry_run
            summary["transaction_committed"]=not dry_run
            if dry_run:
                conn.rollback()
            else:
                conn.commit()
            return summary
        except BaseException:
            conn.rollback()
            raise
        finally:
            db.execute("SELECT RELEASE_LOCK(?)",(LOCK,))
            conn.rollback()


def main():
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation",choices=["dry-run","import"])
    parser.add_argument("--source",required=True)
    parser.add_argument("--workspace",required=True)
    parser.add_argument("--user",choices=["root","quiznext_uat"],default="quiznext_uat")
    parser.add_argument("--ack-local-uat",required=True,action="store_true")
    args=parser.parse_args()
    try:
        import mysql.connector
    except ImportError:
        print("Missing mysql-connector-python; install reviewed requirements",file=sys.stderr)
        return 2
    try:
        password=getpass("MySQL password (not QuizNext admin password): ")
        if args.operation=="import" and input("Stopped local web server and backed up quiznext_uat? Type IMPORT quiznext_uat: ")!="IMPORT quiznext_uat":
            print("Cancelled.")
            return 2
        report=load(args.source,args.workspace,args.user,password,dry_run=args.operation=="dry-run")
        print(intake.canonical(report))
        if args.operation=="import":
            try:
                recon.write_report(report,args.workspace,"mysql-uat-report.json")
            except (OSError,ValueError,intake.IntakeError):
                print("Import committed; report file not written. Preserve terminal aggregate summary.",file=sys.stderr)
        return 0
    except (intake.IntakeError,mysql.connector.Error,OSError,ValueError,KeyError,TypeError,RecursionError):
        print("MySQL UAT rejected; check verified stages, local MySQL 8.4, empty business schema and credentials. No source values printed.",file=sys.stderr)
        return 2


if __name__=="__main__":
    sys.exit(main())
