"""Migration security, benchmark and full paired synthetic restore smoke."""
import concurrent.futures
import json
import os
from pathlib import Path
import sqlite3
import tempfile
import time
import unittest
from contextlib import closing

import backup_migration as backup
import native_load as native
import rehearsal as stage
import reconcile_migration as rec


def fixtures(source, attempts=4):
    rows = {t: [] for t in stage.MAP}

    def add(t, **values):
        rows[t].append({**dict.fromkeys(stage.MAP[t]["fields"]), **values})

    add("eapp_users_group", gid=1, code="GROUP", group_name="Synthetic group")
    add("eapp_users", id=1, gid=1, code="EMP", name="Synthetic employee")
    add("eapp_evaluations", eid=1, evaluation_name="Synthetic evaluation")
    for i in range(1, attempts+1):
        add("eapp_quiz_result", id=i, uid=1, eid=1, gid=1, score="101.230000", percentage="99.990000")
    add("eapp_attitude_results", id=1, uid=1, eval_id=1, score="123.450")
    add("eapp_sale_performances", id=1, code="EMP", eid=1, score="-1.25")
    add("eapp_article", id=1, title="Synthetic archive")
    for t, entries in rows.items():
        (source/(t+".jsonl")).write_text("".join(json.dumps(row)+"\n" for row in entries), encoding="utf-8")


class SafetyRestoreTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.source, self.out = self.root/"input", self.root/"output"
        self.source.mkdir(mode=0o700)
        self.out.mkdir(mode=0o700)
        fixtures(self.source)

    def test_security_rejects_links_public_paths_and_credentials(self):
        with self.assertRaises(ValueError):
            stage.run(self.source, self.source)
        nested = self.source/"nested"
        nested.mkdir(mode=0o700)
        with self.assertRaises(ValueError):
            stage.run(self.source, nested)
        if os.name == "posix":
            public = self.root/"public"
            public.mkdir(mode=0o755)
            with self.assertRaises(ValueError):
                stage.private_dir(public)
            linked = self.root/"linked"
            linked.symlink_to(self.source, target_is_directory=True)
            with self.assertRaises(ValueError):
                stage.private_dir(linked)
            with self.assertRaises(ValueError):
                stage.private_dir(linked/"nested")
            target = self.source/"eapp_help.jsonl"
            original = self.root/"external.jsonl"
            original.write_text("", encoding="utf-8")
            target.unlink()
            target.symlink_to(original)
            with self.assertRaises(ValueError):
                stage.run(self.source, self.out)
            self.assertFalse((self.out/"rehearsal.sqlite").exists())
            target.unlink()
            target.write_text("", encoding="utf-8")
        path = self.source/"eapp_users.jsonl"
        row = json.loads(path.read_text())
        row["password"] = "synthetic-must-not-import"
        path.write_text(json.dumps(row)+"\n", encoding="utf-8")
        with self.assertRaises(ValueError):
            stage.run(self.source, self.out)
        self.assertFalse((self.out/"rehearsal.sqlite").exists())

    def test_paired_backup_restore_and_tamper(self):
        stage.run(self.source, self.out)
        native.run(self.out)
        bundle, restored = self.root/"bundle", self.root/"restored"
        result = backup.create(self.source, self.out, bundle)
        self.assertEqual("PASS", result["backup"])
        self.assertEqual(19, result["files"])
        self.assertFalse(result["release_ready"])
        self.assertEqual("PASS", backup.restore(bundle, restored)["restore"])
        # Verify restored databases, then remove originals to demonstrate that
        # the backup is self-contained (only generated private test files).
        expected = rec.audit(self.source, self.out)
        for name in backup.DBS:
            (self.out/name).unlink()
        for t in stage.MAP:
            (self.source/(t+".jsonl")).unlink()
        self.assertEqual(expected, rec.audit(restored/"input", restored/"output"))
        with self.assertRaises(FileExistsError):
            backup.restore(bundle, restored)
        if os.name == "posix":
            self.assertEqual(0, (restored/"output"/"native-rehearsal.sqlite").stat().st_mode & 0o077)
        corrupted = bundle/"input"/"eapp_article.jsonl"
        corrupted.write_text("tampered\n", encoding="utf-8")
        with self.assertRaisesRegex(rec.Mismatch, "backup_checksum_mismatch"):
            backup.restore(bundle, self.root/"rejected")
        self.assertFalse((self.root/"rejected").exists())

    def test_native_load_and_parallel_read_smoke(self):
        fixtures(self.source, attempts=5000)
        start = time.monotonic()
        staged = stage.run(self.source, self.out)
        t1 = time.monotonic()
        loaded = native.run(self.out)
        t2 = time.monotonic()
        report = rec.audit(self.source, self.out)
        t3 = time.monotonic()
        self.assertEqual(5000, staged["tables"]["eapp_quiz_result"]["candidate"])
        self.assertEqual(5000, loaded["tables"]["eapp_quiz_result"]["loaded"])
        self.assertEqual(5006, report["totals"]["source"])
        self.assertEqual(0, report["totals"]["native_rejected"])
        self.assertEqual("PASS", report["status"])

        def reader(_):
            with closing(stage.read_db(self.out/"native-rehearsal.sqlite")) as db:
                db.execute("BEGIN")
                count = db.execute("SELECT count(*) FROM knowledge_results").fetchone()[0]
                # Read-only connection should reject writes even if requested.
                with self.assertRaises(sqlite3.OperationalError):
                    db.execute("UPDATE knowledge_results SET raw_score=0 WHERE id=1")
                return count, native.verify(db)["native_digest"]

        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:
            results = list(pool.map(reader, range(8)))
        self.assertEqual([(5000, report["native_digest"])]*8, results)
        t4 = time.monotonic()
        # CI smoke guard only, not an agreed SLA. Includes full replay in audit.
        print("synthetic 5006-row full ETL: stage=%.3fs native=%.3fs reconciliation=%.3fs "
              "8 readonly checks/4 workers=%.3fs" % (t1-start,t2-t1,t3-t2,t4-t3))
        self.assertLess(t4-start, 120)


if __name__ == "__main__":
    unittest.main()
