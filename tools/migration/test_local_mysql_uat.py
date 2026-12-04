"""CI-only, fresh MySQL service quiznext_uat with synthetic fixtures."""
from contextlib import closing
import os
from pathlib import Path
import tempfile
import unittest
import local_mysql_uat as mysql_uat
import local_uat as uat
from test_local_results import fixture


@unittest.skipUnless(os.getenv("QUIZNEXT_MYSQL_IMPORT_CI")=="1","requires isolated CI MySQL import schema")
class MysqlUATTests(unittest.TestCase):
    def test_dry_run_commit_and_reject_repeat(self):
        password=os.environ["QUIZNEXT_MYSQL_IMPORT_PASSWORD"]
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            source=folder/"fixture.sql"
            uat.prepare(source,folder,False)
            with closing(mysql_uat.connect("quiznext_uat",password)) as conn:
                db=mysql_uat.Adapter(conn)
                mysql_uat.guard(db)
                stamp="2026-01-01 00:00:00"
                role=db.execute("SELECT id FROM roles WHERE code='system_admin'").fetchone()
                if role is None:
                    rid=db.execute("INSERT INTO roles(code,name,state,created_at,updated_at) VALUES (?,?,?,?,?)",
                                   ("system_admin","Synthetic admin","active",stamp,stamp)).lastrowid
                else:
                    rid=role[0]
                aid=db.execute("INSERT INTO users(login,password,state,password_reset_required,auth_version,created_at,updated_at) VALUES (?,?,?,?,?,?,?)",
                               ("admin","synthetic-test-only","active",0,1,stamp,stamp)).lastrowid
                db.execute("INSERT INTO user_role_grants(user_id,role_id,scope_type,scope_key,valid_from,created_at,updated_at) VALUES (?,?,?,?,?,?,?)",
                           (aid,rid,"organization","organization:all",stamp,stamp,stamp))
                conn.commit()
                before=db.execute("SELECT * FROM users").fetchall()
                conn.rollback()
            preview=mysql_uat.load(source,folder,"quiznext_uat",password,False,True)
            self.assertFalse(preview["transaction_committed"])
            with closing(mysql_uat.connect("quiznext_uat",password)) as conn:
                db=mysql_uat.Adapter(conn)
                self.assertEqual(db.execute("SELECT count(*) FROM employees").fetchone()[0],0)
                self.assertEqual(db.execute("SELECT * FROM users").fetchall(),before)
            result=mysql_uat.load(source,folder,"quiznext_uat",password,False)
            self.assertTrue(result["transaction_committed"])
            self.assertEqual(result["archive_references"],13)
            with closing(mysql_uat.connect("quiznext_uat",password)) as conn:
                db=mysql_uat.Adapter(conn)
                self.assertEqual(db.execute("SELECT * FROM users WHERE login='admin'").fetchall(),before)
                self.assertEqual(db.execute("SELECT count(*) FROM employees").fetchone()[0],1)
                self.assertEqual(db.execute("SELECT count(*) FROM users WHERE state='pending' AND password IS NULL").fetchone()[0],1)
                self.assertEqual(db.execute("SELECT count(*) FROM knowledge_results").fetchone()[0],2)
                self.assertEqual(db.execute("SELECT count(*) FROM assessments").fetchone()[0],2)
                self.assertEqual(db.execute("SELECT count(*) FROM performance_results").fetchone()[0],1)
                self.assertEqual(db.execute("SELECT count(*) FROM legacy_archives").fetchone()[0],13)
            with self.assertRaises(mysql_uat.intake.IntakeError):
                mysql_uat.load(source,folder,"quiznext_uat",password,False)
