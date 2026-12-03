"""Assessment and performance migration with generated rows and real Laravel DDL."""
import json
import sqlite3
import tempfile
import unittest
from contextlib import closing
from pathlib import Path

import native_load as native
import rehearsal as stage


class AssessmentMigrationTest(unittest.TestCase):
    def test_archives_crosswalk_and_precision(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            source, out = root / "input", root / "output"
            source.mkdir(mode=0o700)
            out.mkdir(mode=0o700)
            rows = {table: [] for table in stage.MAP}

            def add(table, **values):
                rows[table].append({**dict.fromkeys(stage.MAP[table]["fields"]), **values})

            add("eapp_users_group", gid=1, code="GROUP", group_name="Synthetic group")
            add("eapp_users", id=1, gid=1, code="EMP", name="Synthetic employee")
            add("eapp_users", id=2, gid=1, code="EMP2", name="Synthetic second employee")
            add("eapp_evaluations", eid=1, evaluation_name="Synthetic cycle")
            add("eapp_quiz_result", id=1, uid=1, eid=1, gid=1, score="99.00")
            scale = '[{"value":0,"label":"Low"},{"value":40,"label":"High"}]'
            add("eapp_attitude_criterias", id=1, question="Synthetic criterion one", q_value=scale)
            add("eapp_attitude_criterias", id=2, question="Synthetic criterion two", q_value=scale)
            add("eapp_attitude_criterias", id=3, question="Invalid scale",
                q_value='[{"value":1,"label":"A"},{"value":1,"label":"B"}]')
            add("eapp_attitude_results", id=1, uid=1, eval_id=1, score="123.450000",
                a_value='[{"prompt":"Historic criterion","points":"12.345","comment":"Synthetic note"}]',
                status=1, code_rsm="UNKNOWN", confirm_day="2025-01-01")
            add("eapp_attitude_results", id=2, uid=1, eval_id=1, score="121",
                a_value='{"unknown":"format"}')
            add("eapp_attitude_results", id=3, uid=2, eval_id=1, score="1.1234567")
            add("eapp_attitude_results", id=4, uid=999, eval_id=1, score="1")
            add("eapp_sale_performances", id=1, code="EMP", eid=1, score="150.123456", add_date="2025-01-01")
            add("eapp_sale_performances", id=2, code="EMP", eid=1, score="-1.25")
            add("eapp_sale_performances", id=3, code="EMP2", eid=1, score="0")
            add("eapp_sale_performances", id=4, code="emp", eid=1, score="10")
            add("eapp_sale_performances", id=5, code="MISSING", eid=1, score="10")
            add("eapp_sale_performances", id=6, code="EMP", eid=1, score="1.1234567")
            add("eapp_sale_performances", id=7, code="EMP", eid=1, score=None)
            for table, items in rows.items():
                (source / (table + ".jsonl")).write_text(
                    "".join(json.dumps(r) + "\n" for r in items), encoding="utf-8")
            stage.run(source, out)
            report = native.run(out)
            self.assertEqual({"loaded":2,"rejected":1,"not_candidate":0}, report["tables"]["eapp_attitude_criterias"])
            self.assertEqual({"loaded":2,"rejected":1,"not_candidate":1}, report["tables"]["eapp_attitude_results"])
            self.assertEqual({"loaded":3,"rejected":4,"not_candidate":0}, report["tables"]["eapp_sale_performances"])
            self.assertEqual(0, len(report["unimplemented_source_tables"]))
            self.assertFalse(report["release_ready"])
            self.assertEqual(report, native.run(out))
            path = out / "native-rehearsal.sqlite"
            with closing(stage.read_db(path)) as db:
                self.assertEqual(1, db.execute("SELECT count(*) FROM assessment_templates").fetchone()[0])
                self.assertEqual(1, db.execute("SELECT count(*) FROM assessment_template_versions").fetchone()[0])
                self.assertEqual([(1,None,None),(2,None,None)], db.execute(
                    "SELECT ordinal,weight,max_points FROM assessment_criteria ORDER BY ordinal").fetchall())
                self.assertEqual([(1,123.45,"legacy_archived",None,None),
                                  (2,121,"legacy_archived",None,None)], db.execute(
                    "SELECT revision,score,state,template_version_id,reviewer_id FROM assessments ORDER BY id").fetchall())
                self.assertEqual(("Historic criterion",12.345,None,None), db.execute(
                    "SELECT prompt_snapshot,points,criterion_id,template_version_id FROM assessment_answers").fetchone())
                self.assertEqual([(1,150.123456,"legacy_archived",None),(2,-1.25,"legacy_archived",None),
                                  (1,0,"legacy_archived",None)], db.execute(
                    "SELECT revision,score,state,recorded_by FROM performance_results ORDER BY id").fetchall())
                self.assertEqual(2, db.execute("SELECT count(*) FROM evaluation_participants").fetchone()[0])
                self.assertEqual(6, db.execute("SELECT count(*) FROM legacy_id_maps WHERE target_table='evaluation_participants'").fetchone()[0])
                self.assertEqual(8, db.execute("SELECT count(*) FROM legacy_archives").fetchone()[0])
                self.assertEqual(0, db.execute("SELECT count(*) FROM assessments WHERE state='approved'").fetchone()[0])
                self.assertEqual(0, db.execute("SELECT count(*) FROM performance_results WHERE state='approved'").fetchone()[0])
            with closing(stage.read_db(out / "rehearsal.sqlite")) as db:
                raw = db.execute("SELECT payload FROM staged WHERE source_table='eapp_attitude_results' AND source_key='1'").fetchone()[0]
                self.assertEqual("123.450000", json.loads(raw)["score"])
            with sqlite3.connect(path) as db:
                db.execute("UPDATE performance_results SET state='approved' WHERE id=1")
            with self.assertRaises(native.Rejected):
                native.run(out)


if __name__ == "__main__":
    unittest.main()
