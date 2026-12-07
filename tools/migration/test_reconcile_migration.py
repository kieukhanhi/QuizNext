"""Reconciliation across all 17 synthetic sources, including tamper detection."""
import json
import sqlite3
import tempfile
import unittest
from pathlib import Path
from contextlib import closing

import native_load as native
import rehearsal as stage
import reconcile_migration as rec


class ReconciliationTest(unittest.TestCase):
    def test_all_tables_and_tampering(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            source, out = root / "input", root / "output"
            source.mkdir(mode=0o700)
            out.mkdir(mode=0o700)
            rows = {t: [] for t in stage.MAP}

            def add(t, **values):
                rows[t].append({**dict.fromkeys(stage.MAP[t]["fields"]), **values})

            add("eapp_users_group", gid=1, code="G", group_name="Synthetic group")
            add("eapp_users", id=1, gid=1, code="EMP", name="Synthetic employee")
            add("eapp_users", id=2, gid=1, code="EMP2", name="Synthetic second")
            add("eapp_evaluations", eid=1, evaluation_name="Synthetic evaluation")
            add("eapp_quiz_category", cid=1, category_name="Synthetic category")
            add("eapp_quiz_bank", id=1, question="Question", q_value='{"A":"One","B":"Two","C":"Three","D":"Four"}',
                answers="B", level="easy", quiz_cid=1, ugid=1)
            add("eapp_quiz_exam", id=1, quizze_name="Exam", eid=1, gid="1", quizze_time=30,
                quizze_cate='[{"chude":1,"level":"easy","question":1}]')
            add("eapp_quiz_result", id=1, uid=1, eid=1, gid=1, score="10.2500", percentage="20")
            add("eapp_quiz_result", id=2, uid=2, eid=1, gid=1, score="11.7500", percentage="30")
            add("eapp_quiz_result_log", id=1, uid=1, eid=1, gid=1, score="101.23")
            add("eapp_quiz_result_log", id=2, uid=999, eid=1, gid=1, score="9")
            add("eapp_attitude_criterias", id=1, question="Criterion", q_value='[{"value":0,"label":"Low"},{"value":40,"label":"High"}]')
            add("eapp_attitude_results", id=1, uid=1, eval_id=1, score="123.45",
                a_value='[{"prompt":"Historic criterion","points":"12.345"}]')
            add("eapp_sale_performances", id=1, code="EMP", eid=1, score="-1.25")
            add("eapp_sale_performances", id=2, code="EMP", eid=1, score="0.1234567")
            add("eapp_passport_quizz", id=1, name="Task", gid="[1]")
            add("eapp_passport_result", id=1, uid=1, pid=1, taskname="Old task", year=2025,time=1)
            add("eapp_passport_feedback", id=1, uid=1, rid=1, feedback="Feedback")
            add("eapp_users_feedback", id=1, code="UNKNOWN", note="Unmatched support")
            add("eapp_help", id=1, title="Help", note="Plain text", gid=1)
            add("eapp_article", id=7, title="Archive", public=1)
            add("eapp_article", id=7, title="Archive", public=1)
            for table, items in rows.items():
                (source / (table+".jsonl")).write_text("".join(json.dumps(r)+"\n" for r in items), encoding="utf-8")
            stage.run(source, out)
            native.run(out)
            report = rec.audit(source, out)
            self.assertEqual("PASS", report["status"])
            self.assertFalse(report["release_ready"])
            self.assertEqual(17, len(report["tables"]))
            self.assertEqual(22, report["totals"]["source"])
            self.assertEqual(2, report["totals"]["archive_only"])
            self.assertEqual(1, report["totals"]["staging_quarantined"])
            self.assertEqual(1, report["totals"]["native_rejected"])
            self.assertEqual(18, report["totals"]["migrated"])
            self.assertEqual("22.0000", report["scores_loaded_subset"]["eapp_quiz_result.score"]["source"])
            rec.write_reports(out, report)
            self.assertEqual(18, len((out/"reconciliation.csv").read_text().splitlines()))
            self.assertFalse(json.loads((out/"reconciliation.json").read_text())["release_ready"])
            with self.assertRaises(rec.Mismatch):
                rec.write_reports(out, report)
            # Swap two scores: aggregate total remains identical, row-level
            # comparison must still fail.
            path = out/"native-rehearsal.sqlite"
            with sqlite3.connect(path) as db:
                db.execute("UPDATE knowledge_results SET raw_score=CASE WHEN id=1 THEN 11.75 WHEN id=2 THEN 10.25 ELSE raw_score END")
            with self.assertRaisesRegex(rec.Mismatch, "individual_score_mismatch"):
                rec.audit(source, out)
            with sqlite3.connect(path) as db:
                db.execute("UPDATE knowledge_results SET raw_score=CASE WHEN id=1 THEN 10.25 WHEN id=2 THEN 11.75 ELSE raw_score END")
                db.execute("UPDATE legacy_id_maps SET source_digest=? WHERE source_table='eapp_help'", ("0"*64,))
            with self.assertRaisesRegex(rec.Mismatch, "crosswalk_source_mismatch"):
                rec.audit(source, out)
            with closing(stage.read_db(out/"rehearsal.sqlite")) as ledger:
                dh = ledger.execute("SELECT source_digest FROM staged WHERE source_table='eapp_help'").fetchone()[0]
            with sqlite3.connect(path) as db:
                db.execute("UPDATE legacy_id_maps SET source_digest=? WHERE source_table='eapp_help'", (dh,))
                db.execute("UPDATE passport_submissions SET employee_id=2")
            with self.assertRaisesRegex(rec.Mismatch, "passport_(submission|feedback)_owner_mismatch"):
                rec.audit(source, out)
            with sqlite3.connect(path) as db:
                db.execute("UPDATE passport_submissions SET employee_id=1")
                # Alter a field not directly covered: replay must still detect.
                db.execute("UPDATE questions SET code='ALTERED'")
            with self.assertRaisesRegex(rec.Mismatch, "native_replay_mismatch"):
                rec.audit(source, out)
            original = source/"eapp_article.jsonl"
            original.write_text(original.read_text().replace("Archive", "Changed"), encoding="utf-8")
            with self.assertRaisesRegex(rec.Mismatch, "source_staging_row_mismatch"):
                rec.audit(source, out)


if __name__ == "__main__":
    unittest.main()
