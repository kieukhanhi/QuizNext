from pathlib import Path
from contextlib import closing
import sqlite3
import tempfile
import unittest
import local_sql_intake as intake
import local_passport as passport
import local_results as results
import local_reconcile as recon
from test_local_results import fixture


class ReconciliationTests(unittest.TestCase):
    def test_account_and_detect_changes(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            results.run("stage",folder)
            passport.run("stage",folder)
            source=folder/"fixture.sql"
            before={p.name:p.read_bytes() for p in folder.iterdir()}
            report=recon.reconcile(source,folder)
            self.assertEqual(report["source_tables"],17)
            self.assertEqual(report["totals"],{"source":13,"prepared":4,"archived":6,"quarantined":3})
            self.assertEqual(report["score_checks"]["eapp_quiz_result"]["archived_scores_verified"],1)
            self.assertEqual(report["score_checks"]["eapp_attitude_results"]["quarantined_scores_retained"],1)
            self.assertEqual({p.name:p.read_bytes() for p in folder.iterdir()},before)
            recon.write_report(report,folder)
            with self.assertRaises(intake.IntakeError):
                recon.write_report(report,folder)
            with self.assertRaises(intake.IntakeError):
                recon.reconcile(source,folder,True)
            source.write_bytes(before[source.name]+b"\n")
            with self.assertRaises(intake.IntakeError):
                recon.reconcile(source,folder)
            source.write_bytes(before[source.name])
            with closing(sqlite3.connect(folder/"results-preview.sqlite")) as db:
                db.execute("UPDATE result_candidates SET source_score='99'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                recon.reconcile(source,folder)
