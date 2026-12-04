"""Synthetic quiz definition tests; no real SQL or app DB."""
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
from test_local_sql_intake import dump


def fixture(folder):
    opts = """'{"1":"A","2":"B","3":"C","4":"D"}'"""
    rules = """'[{"chude":"8","level":"0","question":"2"}]'"""
    src=folder/"fixture.sql"
    src.write_text(dump([
        ("eapp_users_group",{"gid":"1","code":"'G'","group_name":"'Group'"}),
        ("eapp_evaluations",{"eid":"9","evaluation_name":"'Period'"}),
        ("eapp_quiz_category",{"cid":"8","category_name":"'Category'"}),
        ("eapp_quiz_bank",{"id":"1","question":"'Câu hỏi'","q_value":opts,"answers":"3",
                          "level":"0","quiz_cid":"8","ugid":"1","question_images":"'local.png'"}),
        ("eapp_quiz_bank",{"id":"2","question":"'Invalid'","q_value":opts,"answers":"5",
                          "level":"1","quiz_cid":"8","ugid":"1"}),
        ("eapp_quiz_exam",{"id":"1","quizze_name":"'Exam'","eid":"9","gid":"'1'",
                           "quizze_cate":rules,"quizze_time":"60","start_day":"'2016-01-01 00:00:00'"}),
        ("eapp_quiz_exam",{"id":"2","quizze_name":"'Broken'","eid":"9","gid":"'1'",
                           "quizze_cate":"'broken'","quizze_time":"60"}),
        ("eapp_quiz_exam",{"id":"3","quizze_name":"'Unknown cycle'","eid":"99","gid":"'1'",
                           "quizze_cate":rules,"quizze_time":"60"}),
    ]),encoding="utf-8")
    intake.run("stage",src,folder)
    catalog.run("stage",folder)
    employees.run("stage",folder)
    evaluations.run("stage",folder)


class QuizTests(unittest.TestCase):
    def test_preserve_and_reconcile(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            before={p.name:p.read_bytes() for p in folder.iterdir()}
            report=quiz.run("dry-run",folder)
            self.assertEqual(report["questions_prepared"],1)
            self.assertEqual(report["options_prepared"],4)
            self.assertEqual(report["exams_prepared"],1)
            self.assertEqual(report["exam_rules_prepared"],1)
            self.assertEqual(report["tables"]["eapp_quiz_exam"]["quarantined"],2)
            self.assertEqual(report["source_levels"],{"0":1})
            self.assertFalse(report["difficulty_mapping_approved"])
            self.assertFalse((folder/"quiz-preview.sqlite").exists())
            self.assertEqual(quiz.run("stage",folder),report)
            self.assertEqual(quiz.run("verify",folder),report)
            for name,data in before.items():
                self.assertEqual((folder/name).read_bytes(),data)
            target=folder/"quiz-preview.sqlite"
            original=target.read_bytes()
            with self.assertRaises(intake.IntakeError):
                quiz.run("stage",folder)
            self.assertEqual(target.read_bytes(),original)
            with closing(sqlite3.connect(target)) as db:
                self.assertEqual(db.execute("PRAGMA foreign_key_check").fetchall(),[])
                self.assertEqual(db.execute("SELECT source_key FROM option_candidates WHERE is_correct=1").fetchall(),[("3",)])
                self.assertEqual(db.execute("SELECT source_level,source_count FROM exam_rule_candidates").fetchone(),("0","2"))
                self.assertEqual(db.execute("SELECT source_duration,source_start,state FROM exam_candidates").fetchone(),("60","2016-01-01 00:00:00","draft"))
                self.assertEqual(db.execute("SELECT count(*) FROM source_ledger").fetchone()[0],6)
                db.execute("UPDATE option_candidates SET label='altered'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                quiz.run("verify",folder)

    def test_prior_stage_required(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            with closing(sqlite3.connect(folder/"evaluation-preview.sqlite")) as db:
                db.execute("UPDATE cycle_candidates SET name='changed'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                quiz.run("stage",folder)
            self.assertFalse((folder/"quiz-preview.sqlite").exists())

    def test_duplicate_json_key(self):
        with self.assertRaises(ValueError):
            quiz.parse('{"1":"A","1":"B"}')

    def test_numeric_label_not_coerced(self):
        self.assertFalse(quiz.text_ok(quiz.parse('{"1":42}')["1"]))
        self.assertFalse(quiz.numeric(True,True))

if __name__=="__main__":
    unittest.main()
