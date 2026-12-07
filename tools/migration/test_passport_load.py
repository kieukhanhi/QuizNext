"""Passport/support synthetic load against the Laravel SQLite schema."""
import json
import sqlite3
import tempfile
import unittest
from contextlib import closing
from pathlib import Path

import native_load as native
import rehearsal as stage


class PassportMigrationTest(unittest.TestCase):
    def test_passport_support_and_duplicate_articles(self):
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
            add("eapp_users", id=2, gid=1, code="EMP2", name="Synthetic other")
            add("eapp_passport_quizz", id=1, name="Synthetic task", gid='[1,1]', admin_id=2, feedback=1)
            add("eapp_passport_quizz", id=2, name="Missing group", gid='[999]')
            add("eapp_passport_result", id=1, uid=1, pid=1, taskname="Synthetic task", year=2025, time=1,
                datecomplete="2025-01-01", status=1)
            add("eapp_passport_result", id=2, uid=1, pid=1, taskname="Synthetic task", year=2025, time=1)
            add("eapp_passport_result", id=3, uid=1, pid=1, taskname="Older task name", year=2025, time=1)
            add("eapp_passport_result", id=4, uid=1, pid=1, taskname="Bad period", year=2025, time=3)
            add("eapp_passport_result", id=5, uid=1, pid=2, taskname="Missing native task", year=2025, time=2)
            add("eapp_passport_feedback", id=1, uid=1, rid=1, admin_id=2, feedback="Synthetic comment")
            add("eapp_passport_feedback", id=2, uid=2, rid=1, feedback="Wrong owner")
            add("eapp_passport_feedback", id=3, uid=1, rid=2, feedback="Unknown author")
            add("eapp_users_feedback", id=1, code="EMP", gid=1, note="Synthetic support")
            add("eapp_users_feedback", id=2, code="UNKNOWN", note="Unmatched support", email="synthetic@example.invalid")
            add("eapp_help", id=1, title="Synthetic help", note="Plain text", gid='[1]')
            add("eapp_help", id=2, title="Unverified video", video="https://example.invalid/media")
            add("eapp_help", id=3, title="Markup", note="<script>test</script>", gid=1)
            add("eapp_article", id=7, title="Synthetic archive", public=1)
            add("eapp_article", id=7, title="Synthetic archive", public=1)
            for table, items in rows.items():
                (source / (table + ".jsonl")).write_text(
                    "".join(json.dumps(r) + "\n" for r in items), encoding="utf-8")
            stage.run(source, out)
            result = native.run(out)
            self.assertEqual({"loaded":1,"rejected":1,"not_candidate":0}, result["tables"]["eapp_passport_quizz"])
            self.assertEqual({"loaded":3,"rejected":1,"not_candidate":1}, result["tables"]["eapp_passport_result"])
            self.assertEqual({"loaded":2,"rejected":0,"not_candidate":1}, result["tables"]["eapp_passport_feedback"])
            self.assertEqual(2, result["tables"]["eapp_users_feedback"]["loaded"])
            self.assertEqual(1, result["tables"]["eapp_help"]["loaded"])
            self.assertEqual(2, result["tables"]["eapp_help"]["rejected"])
            self.assertEqual(2, result["tables"]["eapp_article"]["loaded"])
            self.assertEqual([], result["unimplemented_source_tables"])
            self.assertFalse(result["release_ready"])
            self.assertEqual(result, native.run(out))
            path = out / "native-rehearsal.sqlite"
            with closing(stage.read_db(path)) as db:
                self.assertEqual((2025,1,"archived",None), db.execute(
                    "SELECT year,period_no,state,completion_policy FROM passport_periods").fetchone())
                self.assertEqual([("Synthetic task","draft"),("Synthetic task","retired"),("Older task name","retired")],
                                 db.execute("SELECT name,state FROM passport_task_versions ORDER BY id").fetchall())
                self.assertEqual([(1,"legacy_archived","2025-01-01"),(2,"legacy_archived",None),(1,"legacy_archived",None)],
                                 db.execute("SELECT revision,state,completed_on FROM passport_submissions ORDER BY id").fetchall())
                self.assertEqual([(2,), (None,)], db.execute("SELECT author_id FROM passport_feedback ORDER BY id").fetchall())
                self.assertEqual([(1,"legacy_archived"),(None,"legacy_archived")], db.execute(
                    "SELECT employee_id,state FROM support_feedback ORDER BY id").fetchall())
                self.assertEqual(("draft",None,None), db.execute("SELECT state,published_at,video_file_id FROM help_articles").fetchone())
                archived = db.execute("SELECT source_key,source_digest FROM legacy_archives WHERE source_table='eapp_article' ORDER BY id").fetchall()
                self.assertEqual(2, len(archived))
                self.assertNotEqual(archived[0][0], archived[1][0])
                self.assertEqual(archived[0][1], archived[1][1])
                self.assertEqual(0, db.execute("SELECT count(*) FROM notifications").fetchone()[0])
            with sqlite3.connect(path) as db:
                db.execute("UPDATE passport_submissions SET state='confirmed' WHERE id=1")
            with self.assertRaises(native.Rejected):
                native.run(out)


if __name__ == "__main__":
    unittest.main()
