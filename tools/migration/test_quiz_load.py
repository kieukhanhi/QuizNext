"""Synthetic fixtures using the actual Laravel schema; no legacy production access."""
import json
import sqlite3
import tempfile
import unittest
from contextlib import closing
from pathlib import Path

import native_load as native
import rehearsal as stage


class QuizMigrationTest(unittest.TestCase):
    def test_draft_and_history(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            source, out = root / "input", root / "output"
            source.mkdir(mode=0o700)
            out.mkdir(mode=0o700)
            rows = {table: [] for table in stage.MAP}

            def add(table, **values):
                rows[table].append({**dict.fromkeys(stage.MAP[table]["fields"]), **values})

            add("eapp_users_group", gid=1, code="GROUP", group_name="Synthetic group")
            add("eapp_users", id=1, gid=1, code="EMP", name="Synthetic person")
            add("eapp_evaluations", eid=1, evaluation_name="Synthetic cycle")
            add("eapp_quiz_category", cid=1, category_name="Synthetic category")
            bank = dict(question="Synthetic question?", q_value='{"D":"Four","B":"Two","A":"One","C":"Three"}',
                        answers="B", level="easy", quiz_cid=1, ugid=1)
            add("eapp_quiz_bank", id=1, **bank)
            add("eapp_quiz_bank", id=2, **{**bank, "answers": "Z"})
            add("eapp_quiz_bank", id=3, **{**bank, "question_images": "../unverified.png"})
            add("eapp_quiz_bank", id=4, **{**bank, "level": "1"})
            add("eapp_quiz_bank", id=5, **{**bank, "q_value": '["A","B","C","D"]'})
            exam = dict(quizze_name="Synthetic exam", eid=1, gid="1,1", quizze_time=30,
                        quizze_cate='[{"chude":1,"level":"easy","question":1}]',
                        start_day="2026-01-01", end_day="2026-01-02")
            add("eapp_quiz_exam", id=1, **exam)
            add("eapp_quiz_exam", id=2, **{**exam, "gid": "999"})
            add("eapp_quiz_exam", id=3, **{**exam, "quizze_cate": '[{"chude":1,"level":"easy","question":0}]'})
            hist = dict(uid=1, eid=1, gid=1, score="101.2300", percentage="99.990000",
                        question='["Historic question"]', q_value='[["A","B","C","D"]]',
                        answers='["B"]', right_answer='["B"]', replay=1,
                        starting_time="2025-01-01 00:00:00")
            add("eapp_quiz_result", id=1, **hist)
            add("eapp_quiz_result_log", id=1, **hist)
            add("eapp_quiz_result_log", id=2, **{**hist, "score": "0.1234567"})
            add("eapp_quiz_result_log", id=3, **{**hist, "uid": 999})
            for table, items in rows.items():
                (source / (table + ".jsonl")).write_text(
                    "".join(json.dumps(r) + "\n" for r in items), encoding="utf-8")
            stage.run(source, out)
            report = native.run(out)
            self.assertEqual(1, report["tables"]["eapp_quiz_bank"]["loaded"])
            self.assertEqual(4, report["tables"]["eapp_quiz_bank"]["rejected"])
            self.assertEqual(1, report["tables"]["eapp_quiz_exam"]["loaded"])
            self.assertEqual(2, report["tables"]["eapp_quiz_exam"]["rejected"])
            self.assertEqual(1, report["tables"]["eapp_quiz_result_log"]["loaded"])
            self.assertEqual(1, report["tables"]["eapp_quiz_result_log"]["rejected"])
            self.assertEqual(1, report["tables"]["eapp_quiz_result_log"]["not_candidate"])
            self.assertEqual(6, len(report["unimplemented_source_tables"]))
            self.assertFalse(report["release_ready"])
            self.assertEqual(report, native.run(out))
            path = out / "native-rehearsal.sqlite"
            with closing(stage.read_db(path)) as db:
                self.assertEqual([(1, "One", 0), (2, "Two", 1), (3, "Three", 0), (4, "Four", 0)],
                                 db.execute("SELECT ordinal,label,is_correct FROM question_options ORDER BY ordinal").fetchall())
                self.assertEqual((1800, None, None, "draft"), db.execute(
                    "SELECT duration_seconds,opens_at,closes_at,state FROM exam_versions").fetchone())
                self.assertEqual(1, db.execute("SELECT count(*) FROM exam_version_groups").fetchone()[0])
                self.assertEqual(1, db.execute("SELECT count(*) FROM evaluation_participants").fetchone()[0])
                self.assertEqual(2, db.execute("SELECT count(*) FROM legacy_id_maps WHERE target_table='evaluation_participants'").fetchone()[0])
                self.assertEqual([(1, "legacy_archived", None), (2, "legacy_archived", None)],
                                 db.execute("SELECT attempt_no,state,exam_version_id FROM exam_attempts ORDER BY attempt_no").fetchall())
                self.assertEqual([(101.23, 99.99, None), (101.23, 99.99, None)],
                                 db.execute("SELECT raw_score,percentage,max_score FROM knowledge_results ORDER BY id").fetchall())
                self.assertEqual(2, db.execute("SELECT count(*) FROM legacy_archives").fetchone()[0])
                self.assertEqual(0, db.execute("SELECT count(*) FROM attempt_questions").fetchone()[0])
                self.assertEqual(0, db.execute("SELECT count(*) FROM retake_grants").fetchone()[0])
            with closing(stage.read_db(out / "rehearsal.sqlite")) as db:
                raw = db.execute("SELECT payload FROM staged WHERE source_table='eapp_quiz_result'").fetchone()[0]
                self.assertEqual("101.2300", json.loads(raw)["score"])
            with sqlite3.connect(path) as db:
                db.execute("UPDATE exams SET state='published'")
            with self.assertRaises(native.Rejected):
                native.run(out)


if __name__ == "__main__":
    unittest.main()
