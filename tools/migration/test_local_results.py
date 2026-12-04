"""Synthetic historical result fixtures only."""
from contextlib import closing
from pathlib import Path
import sqlite3
import tempfile
import unittest
import local_sql_intake as intake
import local_catalog as catalog
import local_employees as employees
import local_evaluations as evaluations
import local_quiz as quiz
import local_results as results
from test_local_sql_intake import dump


def fixture(folder):
    src=folder/"fixture.sql"
    src.write_text(dump([
        ("eapp_users_group",{"gid":"1","code":"'G'","group_name":"'Group'"}),
        ("eapp_users",{"id":"10","gid":"1","code":"'AAA'","name":"'Synthetic A'"}),
        ("eapp_evaluations",{"eid":"9","evaluation_name":"'Period'"}),
        ("eapp_quiz_result",{"id":"1","uid":"10","eid":"9","score":"'0.0000'","percentage":"'12.3400'","question":"'historical question'"}),
        ("eapp_quiz_result_log",{"id":"1","uid":"10","eid":"9","score":"'2.50'","percentage":"'50'"}),
        ("eapp_attitude_results",{"id":"2","uid":"10","eval_id":"9","score":"0","a_value":"''","status":"'confirmed'"}),
        ("eapp_attitude_results",{"id":"2","uid":"10","eval_id":"9","score":"0","a_value":"''","status":"'confirmed'"}),
        ("eapp_attitude_results",{"id":"3","uid":"999","eval_id":"9","score":"30"}),
        ("eapp_sale_performances",{"id":"4","code":"'AAA'","eid":"9","score":"'115.000000'"}),
        ("eapp_sale_performances",{"id":"5","code":"'AAA'","eid":"9","score":"'N/A'"}),
        ("eapp_sale_performances",{"id":"6","code":"'UNKNOWN'","eid":"9","score":"'7'"}),
        ("eapp_attitude_criterias",{"id":"1","question":"'Criterion'","q_value":"""'{"1":"40","2":"30","3":"20","4":"10"}'"""}),
        ("eapp_attitude_criterias",{"id":"2","question":"'Bad scale'","q_value":"""'{"1":"40","1":"30"}'"""}),
    ]),encoding="utf-8")
    intake.run("stage",src,folder)
    catalog.run("stage",folder)
    employees.run("stage",folder)
    evaluations.run("stage",folder)
    quiz.run("stage",folder)


class ResultTests(unittest.TestCase):
    def test_source_scores_and_duplicate_evidence(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            before={p.name:p.read_bytes() for p in folder.iterdir()}
            report=results.run("dry-run",folder)
            self.assertEqual(report["results_prepared"],6)
            self.assertEqual(report["results_quarantined"],2)
            self.assertEqual(report["prepared_by_kind"],{"knowledge":2,"attitude":2,"performance":2})
            self.assertEqual(report["criteria_prepared"],1)
            self.assertEqual(report["scale_entries_prepared"],4)
            self.assertEqual(report["blank_attitude_zero_source"],2)
            self.assertEqual(report["scores_recalculated"],0)
            self.assertFalse(report["scoring_policy_approved"])
            self.assertFalse((folder/"results-preview.sqlite").exists())
            self.assertEqual(results.run("stage",folder),report)
            self.assertEqual(results.run("verify",folder),report)
            for name,data in before.items():
                self.assertEqual((folder/name).read_bytes(),data)
            target=folder/"results-preview.sqlite"
            original=target.read_bytes()
            with self.assertRaises(intake.IntakeError):
                results.run("stage",folder)
            self.assertEqual(target.read_bytes(),original)
            with closing(sqlite3.connect(target)) as db:
                self.assertEqual(db.execute("PRAGMA foreign_key_check").fetchall(),[])
                self.assertEqual(db.execute("SELECT source_score,source_percentage,typeof(source_score) FROM result_candidates WHERE source_table='eapp_quiz_result'").fetchone(),("0.0000","12.3400","text"))
                self.assertEqual(db.execute("SELECT count(*) FROM result_candidates WHERE source_table='eapp_attitude_results' AND source_key='2' AND state='legacy_archived'").fetchone()[0],2)
                self.assertEqual(db.execute("SELECT count(*) FROM source_ledger").fetchone()[0],10)
                self.assertEqual(db.execute("SELECT source_score FROM result_candidates WHERE source_key='5' AND kind='performance'").fetchone()[0],"N/A")
                self.assertEqual(db.execute("SELECT weight,max_points FROM criterion_candidates").fetchone(),(None,None))
                db.execute("UPDATE result_candidates SET source_score='999'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                results.run("verify",folder)

    def test_prior_quiz_tamper_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            with closing(sqlite3.connect(folder/"quiz-preview.sqlite")) as db:
                db.execute("UPDATE manifest SET report='altered'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                results.run("stage",folder)
            self.assertFalse((folder/"results-preview.sqlite").exists())

    def test_decimal_compatibility_without_rounding(self):
        self.assertIsNone(results.score_issue("115.000000"))
        self.assertEqual(results.score_issue("0.0000001"),"score_outside_native_decimal")
        self.assertEqual(results.score_issue("1000000000000"),"score_outside_native_decimal")
        self.assertEqual(results.score_issue("N/A"),"invalid_score_lexeme")
        self.assertEqual(results.score_issue("",True),"missing_score")
        self.assertEqual(results.score_issue(None),"blank_score")

if __name__=="__main__":
    unittest.main()
