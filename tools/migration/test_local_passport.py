"""Synthetic Passport/support fixtures only."""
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
import local_passport as passport
from test_local_sql_intake import dump


def fixture(folder):
    src=folder/"fixture.sql"
    src.write_text(dump([
        ("eapp_users_group",{"gid":"1","code":"'G'","group_name":"'Group'"}),
        ("eapp_users",{"id":"10","gid":"1","code":"'AAA'","name":"'Synthetic A'"}),
        ("eapp_users",{"id":"20","gid":"1","code":"'BBB'","name":"'Synthetic B'"}),
        ("eapp_passport_quizz",{"id":"1","name":"'Task'","gid":"""'["1"]'""","admin_id":"20","feedback":"1"}),
        ("eapp_passport_quizz",{"id":"2","name":"'Invalid task'","gid":"""'["99"]'"""}),
        ("eapp_passport_result",{"id":"1","uid":"10","pid":"1","taskname":"'Historical title'","year":"2017","time":"1","datecomplete":"'27/02/2017'"}),
        ("eapp_passport_result",{"id":"2","uid":"10","pid":"1","taskname":"'Historical title'","year":"2017","time":"1"}),
        ("eapp_passport_result",{"id":"3","uid":"10","pid":"2","taskname":"'Unresolved'","year":"2017","time":"1"}),
        ("eapp_passport_feedback",{"id":"1","uid":"10","rid":"1","feedback":"'Same body'","admin_id":"0"}),
        ("eapp_passport_feedback",{"id":"2","uid":"10","rid":"1","feedback":"'Same body'","admin_id":"20"}),
        ("eapp_passport_feedback",{"id":"3","uid":"20","rid":"1","feedback":"'Wrong owner'"}),
        ("eapp_passport_feedback",{"id":"4","uid":"10","rid":"3","feedback":"'Unresolved submission'"}),
        ("eapp_users_feedback",{"id":"1","code":"'AAA'","gid":"1","note":"'Support'","email":"'private@example.invalid'"}),
        ("eapp_users_feedback",{"id":"2","code":"'MISSING'","gid":"0","note":"'Unknown sender'"}),
        ("eapp_help",{"id":"1","title":"'Help'","note":"'Text'","video":"'guide.mp4'","gid":"1"}),
        ("eapp_article",{"id":"1","title":"'Old article'"}),
    ]),encoding="utf-8")
    intake.run("stage",src,folder)
    catalog.run("stage",folder)
    employees.run("stage",folder)
    evaluations.run("stage",folder)
    quiz.run("stage",folder)
    results.run("stage",folder)


class PassportTests(unittest.TestCase):
    def test_history_and_dependencies(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            before={p.name:p.read_bytes() for p in folder.iterdir()}
            report=passport.run("dry-run",folder)
            self.assertEqual(report["source_rows"],13)
            self.assertEqual(report["tasks_prepared"],1)
            self.assertEqual(report["task_group_links"],1)
            self.assertEqual(report["periods_observed"],1)
            self.assertEqual(report["period_task_links"],1)
            self.assertEqual(report["submissions_archived"],2)
            self.assertEqual(report["passport_feedback_archived"],2)
            self.assertEqual(report["support_archived"],2)
            self.assertEqual(report["support_without_employee"],1)
            self.assertEqual(report["help_prepared"],1)
            self.assertEqual(report["articles_archived"],1)
            self.assertEqual(report["notifications_created"],0)
            self.assertEqual(report["emails_sent"],0)
            self.assertFalse((folder/"passport-support-preview.sqlite").exists())
            self.assertEqual(passport.run("stage",folder),report)
            self.assertEqual(passport.run("verify",folder),report)
            for name,data in before.items():
                self.assertEqual((folder/name).read_bytes(),data)
            path=folder/"passport-support-preview.sqlite"
            original=path.read_bytes()
            with self.assertRaises(intake.IntakeError):
                passport.run("stage",folder)
            self.assertEqual(path.read_bytes(),original)
            with closing(sqlite3.connect(path)) as db:
                self.assertEqual(db.execute("PRAGMA foreign_key_check").fetchall(),[])
                self.assertEqual(db.execute("SELECT source_completed_on FROM submission_candidates WHERE legacy_id='1'").fetchone()[0],"27/02/2017")
                self.assertEqual(db.execute("SELECT count(*) FROM feedback_candidates WHERE body='Same body'").fetchone()[0],2)
                self.assertEqual(db.execute("SELECT observed_admin_employee_id FROM feedback_candidates WHERE legacy_id='1'").fetchone()[0],None)
                self.assertEqual(db.execute("SELECT source_audience,state FROM help_candidates").fetchone(),("1","draft"))
                self.assertEqual(db.execute("SELECT count(*) FROM source_ledger").fetchone()[0],13)
                self.assertNotIn(b"private@example.invalid",original)
                db.execute("UPDATE feedback_candidates SET body='changed'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                passport.run("verify",folder)

    def test_prior_result_tamper_rejected(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            with closing(sqlite3.connect(folder/"results-preview.sqlite")) as db:
                db.execute("UPDATE manifest SET report='changed'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                passport.run("stage",folder)
            self.assertFalse((folder/"passport-support-preview.sqlite").exists())

if __name__=="__main__":
    unittest.main()
