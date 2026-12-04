"""Synthetic-only catalog preview tests."""
from contextlib import closing
from pathlib import Path
import sqlite3
import tempfile
import unittest

import local_sql_intake as intake
import local_catalog as catalog
from test_local_sql_intake import dump


class CatalogTest(unittest.TestCase):
    def fixture(self, folder):
        rows = [
            ("eapp_users_group", {"gid":"1","code":"'grp'","group_name":"'Nhóm A'","level":"2"}),
            ("eapp_users_group", {"gid":"2","code":"'same'","group_name":"'B'"}),
            ("eapp_users_group", {"gid":"3","code":"'SAME'","group_name":"'C'"}),
            ("eapp_users", {"id":"1","gid":"1","title":"' TL '","location":"'North'"}),
            ("eapp_users", {"id":"2","gid":"1","title":"'TL'","location":"'North '"}),
            ("eapp_users", {"id":"3","gid":"2","title":"'tl'","location":"'South'"}),
            ("eapp_users", {"id":"4","gid":"0","title":"''","location":"NULL"}),
        ]
        src = folder / "fixture.sql"
        src.write_text(dump(rows), encoding="utf-8")
        intake.run("stage", src, folder)
        return src

    def test_catalog_order_and_no_assumptions(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            self.fixture(folder)
            before = (folder / "local-intake.sqlite").read_bytes()
            report = catalog.run("dry-run", folder)
            self.assertEqual(report["groups_prepared"],1)
            self.assertEqual(report["groups_quarantined"],2)
            self.assertEqual(report["group_references"],{"resolved":2,"unresolved":1,"missing":1})
            self.assertEqual(report["positions_prepared"],2)
            self.assertEqual(report["locations_observed"],2)
            self.assertEqual(report["org_units_prepared"],0)
            self.assertEqual(report["operational_rows_loaded"],0)
            self.assertFalse((folder / "catalog-preview.sqlite").exists())
            self.assertEqual(catalog.run("stage",folder), report)
            self.assertEqual(catalog.run("verify",folder), report)
            self.assertEqual((folder / "local-intake.sqlite").read_bytes(), before)
            path = folder / "catalog-preview.sqlite"
            old = path.read_bytes()
            with self.assertRaises(intake.IntakeError):
                catalog.run("stage",folder)
            self.assertEqual(path.read_bytes(),old)
            with closing(sqlite3.connect(path)) as db:
                self.assertEqual(db.execute("SELECT state FROM group_candidates").fetchone()[0],"inactive")
                self.assertEqual(db.execute("SELECT employee_count FROM position_candidates WHERE source_title='TL'").fetchone()[0],2)
                db.execute("UPDATE group_candidates SET name='altered'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                catalog.run("verify",folder)

    def test_missing_or_tampered_intake(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            with self.assertRaises(intake.IntakeError):
                catalog.run("dry-run", folder)
            self.fixture(folder)
            with closing(sqlite3.connect(folder / "local-intake.sqlite")) as db:
                db.execute("UPDATE intake_rows SET payload='{}'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                catalog.run("stage",folder)
            self.assertFalse((folder / "catalog-preview.sqlite").exists())

    def test_repo_path_rejected(self):
        with self.assertRaises(intake.IntakeError):
            catalog.run("dry-run",intake.ROOT)

if __name__ == "__main__":
    unittest.main()
