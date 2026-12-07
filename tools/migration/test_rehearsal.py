"""Synthetic-only fixtures; no source data or credentials."""
import json
import os
from pathlib import Path
import sqlite3
import tempfile
import time
import unittest

import rehearsal as etl


class RehearsalTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        root = Path(self.temp.name)
        self.source, self.out = root / "input", root / "output"
        self.source.mkdir(mode=0o700)
        self.out.mkdir(mode=0o700)
        self.rows = {}
        for table, spec in etl.MAP.items():
            row = dict.fromkeys(spec["fields"])
            if spec["key"]:
                row[spec["key"]] = 1
            self.rows[table] = [row]
        self.rows["eapp_users"][0].update(code="EMP-TEST", gid=1)
        self.rows["eapp_users_group"][0].update(code="GROUP-TEST")
        self.rows["eapp_quiz_result"][0].update(uid=1,eid=1,gid=1,score="101.2300",percentage="99.9900")
        self.rows["eapp_quiz_result_log"][0].update(uid=1,eid=1,gid=1,score="101.2300")
        self.rows["eapp_quiz_bank"][0].update(quiz_cid=1,q_value='["A","B","C","D"]')
        self.rows["eapp_passport_result"][0].update(uid=1,pid=1,time=1)
        self.rows["eapp_passport_feedback"][0].update(uid=1,rid=1)
        self.write()

    def write(self):
        for table, rows in self.rows.items():
            (self.source / (table + ".jsonl")).write_text(
                "".join(json.dumps(r) + "\n" for r in rows), encoding="utf-8")

    def test_all_tables_rerun_restore(self):
        result = etl.run(self.source, self.out)
        self.assertEqual(17, len(result["tables"]))
        self.assertEqual(17, sum(t["source"] for t in result["tables"].values()))
        self.assertEqual(1, result["tables"]["eapp_article"]["archived"])
        self.assertEqual(0, sum(t["quarantined"] for t in result["tables"].values()))
        self.assertEqual(0, result["operational_rows_loaded"])
        self.assertFalse(result["release_ready"])
        self.assertEqual(result, etl.run(self.source, self.out))
        with etl.read_db(self.out / "rehearsal.sqlite") as db:
            row = db.execute("SELECT projection FROM staged WHERE source_table='eapp_quiz_result'").fetchone()
            self.assertEqual("101.2300", json.loads(row[0])["raw_score"])
            self.assertEqual(2, db.execute("SELECT count(*) FROM staged WHERE source_table IN ('eapp_quiz_result','eapp_quiz_result_log')").fetchone()[0])
        self.assertEqual("PASS", etl.backup_restore(self.out)["backup_restore"])
        with etl.read_db(self.out / "restored.sqlite") as db:
            self.assertEqual(result, etl.reconcile(db))

    def test_duplicate_orphan_invalid_and_passport(self):
        self.rows["eapp_users"].append({**self.rows["eapp_users"][0], "id":2, "code":"emp-test"})
        self.rows["eapp_quiz_result"][0].update(uid=999,score="NaN")
        self.rows["eapp_quiz_bank"][0]["q_value"] = "{"
        self.rows["eapp_passport_feedback"][0]["uid"] = 2
        self.rows["eapp_help"][0]["add_date"] = "not interpreted in rehearsal"
        self.rows["eapp_article"].append(dict(self.rows["eapp_article"][0]))
        self.write()
        result = etl.run(self.source, self.out)["tables"]
        for table in ("eapp_quiz_result", "eapp_quiz_bank", "eapp_passport_feedback"):
            self.assertEqual(1, result[table]["quarantined"])
        self.assertEqual(2, result["eapp_users"]["quarantined"])
        self.assertEqual(2, result["eapp_article"]["archived"])

    def test_password_and_schema_guard_atomic(self):
        self.rows["eapp_users"][0]["password"] = "synthetic-forbidden"
        self.write()
        with self.assertRaises(ValueError):
            etl.run(self.source, self.out)
        self.assertFalse((self.out / "rehearsal.sqlite").exists())
        del self.rows["eapp_users"][0]["password"]
        self.write()
        (self.source / "eapp_help.jsonl").unlink()
        with self.assertRaises(ValueError):
            etl.run(self.source, self.out)

    def test_changed_snapshot_rejected_and_tamper_detected(self):
        first = etl.run(self.source, self.out)
        self.rows["eapp_quiz_result"][0]["score"] = "1"
        self.write()
        with self.assertRaises(ValueError):
            etl.run(self.source, self.out)
        path = self.out / "rehearsal.sqlite"
        with etl.read_db(path) as db:
            self.assertEqual(first, etl.reconcile(db))
        with sqlite3.connect(path) as db:
            db.execute("UPDATE staged SET payload='{}' WHERE source_table='eapp_users'")
        with etl.read_db(path) as db, self.assertRaises(ValueError):
            etl.reconcile(db)

    def test_small_load_and_reconciliation(self):
        template = self.rows["eapp_quiz_result"][0]
        self.rows["eapp_quiz_result"] = [{**template,"id":i} for i in range(1,5001)]
        self.write()
        start = time.monotonic()
        result = etl.run(self.source, self.out)
        self.assertEqual(5000, result["tables"]["eapp_quiz_result"]["candidate"])
        elapsed = time.monotonic() - start
        print(f"synthetic 5016-row rehearsal: {elapsed:.3f}s")
        self.assertLess(elapsed, 60)  # CI smoke budget, not production SLA

    def test_repo_workspace_refused(self):
        with self.assertRaises(ValueError):
            etl.private_dir(etl.REPO)


if __name__ == "__main__":
    unittest.main()
