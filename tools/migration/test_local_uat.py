"""Synthetic-only integration against migrated Laravel SQLite."""
from contextlib import closing
from pathlib import Path
import sqlite3
import tempfile
import unittest
import local_sql_intake as intake
import local_uat as uat
import native_load as native
from test_local_results import fixture


class LocalUATTests(unittest.TestCase):
    def test_admin_seed_preserved_and_native_scores(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            source=folder/"fixture.sql"
            report=uat.prepare(source,folder,False)
            self.assertEqual(report["totals"]["source"],13)
            seed=folder/"admin-seed.sqlite"
            native.fresh_laravel(seed)
            with closing(sqlite3.connect(seed)) as db:
                db.execute("PRAGMA foreign_keys=ON")
                with db:
                    row=db.execute("SELECT id FROM roles WHERE code='system_admin'").fetchone()
                    role=row[0] if row else native.insert(db,"roles",dict(code="system_admin",name="Synthetic admin",state="active"))
                    admin=native.insert(db,"users",dict(login="admin",password="synthetic-test-only",
                        state="active",password_reset_required=0,auth_version=1))
                    native.insert(db,"user_role_grants",dict(user_id=admin,role_id=role,scope_type="organization",
                        scope_key="organization:all",valid_from=native.STAMP))
            before=seed.read_bytes()
            result=uat.build(source,folder,seed,False)
            self.assertEqual(result["source_rows"],13)
            self.assertEqual(result["archive_references"],13)
            self.assertEqual(seed.read_bytes(),before)
            self.assertTrue(result["admin_preserved"])
            self.assertFalse(result["release_ready"])
            with closing(sqlite3.connect(folder/"quiznext-uat.sqlite")) as db:
                self.assertEqual(db.execute("SELECT password FROM users WHERE login='admin'").fetchone()[0],"synthetic-test-only")
                self.assertEqual(db.execute("SELECT count(*) FROM users WHERE state='pending' AND password IS NULL").fetchone()[0],1)
                self.assertEqual(db.execute("SELECT raw_score,percentage FROM knowledge_results ORDER BY id").fetchall(),[(0,12.34),(2.5,50)])
                self.assertEqual(db.execute("SELECT score FROM performance_results").fetchall(),[(115,)])
                self.assertEqual(db.execute("SELECT count(*) FROM assessments").fetchone()[0],2)
                self.assertEqual(db.execute("PRAGMA foreign_key_check").fetchall(),[])
            with self.assertRaises(intake.IntakeError):
                uat.build(source,folder,seed,False)
            self.assertEqual(seed.read_bytes(),before)
