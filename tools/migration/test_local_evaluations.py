"""Synthetic evaluation preview coverage. No real dump or app connection."""
from contextlib import closing
from pathlib import Path
import sqlite3
import tempfile
import unittest

import local_sql_intake as intake
import local_catalog as catalog
import local_employees as employees
import local_evaluations as evaluations
from test_local_sql_intake import dump


def fixture(folder):
    rows = [
        ("eapp_users_group", {"gid":"1","code":"'GROUP'","group_name":"'Test'"}),
        ("eapp_users", {"id":"10","gid":"1","code":"' AAA '","name":"'Synthetic A'"}),
        ("eapp_users", {"id":"20","gid":"1","code":"'BBB'","name":"'Synthetic B'"}),
        ("eapp_users", {"id":"30","gid":"1","code":"'CCC'","name":"'Synthetic C'"}),
        ("eapp_evaluations", {"eid":"9","evaluation_name":"'Period A'","status":"1"}),
        ("eapp_evaluations", {"eid":"15","evaluation_name":"'Period B'","status":"0"}),
        ("eapp_evaluations", {"eid":"99","evaluation_name":"'Duplicate'"}),
        ("eapp_evaluations", {"eid":"99","evaluation_name":"'Duplicate again'"}),
        ("eapp_quiz_result", {"id":"1","uid":"10","eid":"9","score":"0","gid":"1"}),
        ("eapp_quiz_result_log", {"id":"1","uid":"10","eid":"9","score":"12.3400"}),
        ("eapp_attitude_results", {"id":"2","uid":"10","eval_id":"9","score":"0"}),
        ("eapp_attitude_results", {"id":"2","uid":"10","eval_id":"9","score":"0"}),
        ("eapp_attitude_results", {"id":"3","uid":"999","eval_id":"9"}),
        ("eapp_attitude_results", {"id":"4","uid":"20","eval_id":"99"}),
        ("eapp_sale_performances", {"id":"5","code":"' AAA '","eid":"9","score":"1.50"}),
        ("eapp_sale_performances", {"id":"6","code":"'AAA'","eid":"9"}),
        ("eapp_sale_performances", {"id":"7","code":"'BBB'","eid":"15","score":"2"}),
        ("eapp_quiz_exam", {"id":"1","eid":"9","gid":"'1'"}),
        ("eapp_quiz_exam", {"id":"2","eid":"99","gid":"'1'"}),
    ]
    src = folder / "fixture.sql"
    src.write_text(dump(rows), encoding="utf-8")
    intake.run("stage",src,folder)
    catalog.run("stage",folder)
    employees.run("stage",folder)


class EvaluationTests(unittest.TestCase):
    def test_evidence_preserved_and_not_eligibility(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            fixture(folder)
            prior = {p.name:p.read_bytes() for p in folder.iterdir()}
            report = evaluations.run("dry-run",folder)
            self.assertEqual(report["source_cycles"],4)
            self.assertEqual(report["cycles_prepared"],2)
            self.assertEqual(report["cycles_quarantined"],2)
            self.assertEqual(report["participants_prepared"],2)
            self.assertEqual(report["participants_by_legacy_cycle"],{"9":1,"15":1})
            self.assertEqual(report["evidence_linked"],6)
            self.assertEqual(report["evidence_quarantined"],3)
            self.assertEqual(report["exam_cycle_refs"],{"resolved":1,"unresolved_cycle":1})
            self.assertFalse(report["scoring_policy_approved"])
            self.assertEqual(report["operational_rows_loaded"],0)
            self.assertFalse((folder/"evaluation-preview.sqlite").exists())
            self.assertEqual(evaluations.run("stage",folder),report)
            self.assertEqual(evaluations.run("verify",folder),report)
            for name,data in prior.items():
                self.assertEqual((folder/name).read_bytes(),data)
            target=folder/"evaluation-preview.sqlite"
            before=target.read_bytes()
            with self.assertRaises(intake.IntakeError):
                evaluations.run("stage",folder)
            self.assertEqual(target.read_bytes(),before)
            with closing(sqlite3.connect(target)) as db:
                self.assertEqual(db.execute("PRAGMA foreign_key_check").fetchall(),[])
                self.assertEqual(db.execute("SELECT count(*) FROM participant_candidates WHERE group_id IS NULL AND eligibility_state='unknown'").fetchone()[0],2)
                self.assertEqual(db.execute("SELECT count(*) FROM participant_evidence WHERE source_table='eapp_attitude_results' AND source_key='2'").fetchone()[0],2)
                self.assertEqual(db.execute("SELECT count(*) FROM participant_candidates p JOIN employee_crosswalk e ON e.id=p.employee_id WHERE e.legacy_uid='30'").fetchone()[0],0)
                db.execute("UPDATE cycle_candidates SET name='altered'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                evaluations.run("verify",folder)

    def test_previous_stage_required_and_reconciled(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            with closing(sqlite3.connect(folder/"employee-preview.sqlite")) as db:
                db.execute("UPDATE employee_candidates SET code='changed' WHERE legacy_uid='10'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                evaluations.run("stage",folder)
            self.assertFalse((folder/"evaluation-preview.sqlite").exists())

    def test_repository_path_rejected(self):
        with self.assertRaises(intake.IntakeError):
            evaluations.run("dry-run",intake.ROOT)

if __name__ == "__main__":
    unittest.main()
