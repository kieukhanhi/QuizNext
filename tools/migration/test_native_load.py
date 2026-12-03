"""Native master data rehearsal using real Laravel migrations, synthetic SQLite only."""
import json
import sqlite3
import tempfile
import unittest
from contextlib import closing
from pathlib import Path

import native_load as native
import rehearsal as etl


class NativeLoadTest(unittest.TestCase):
    def test_native_load_and_crosswalk(self):
        with tempfile.TemporaryDirectory() as tmp:
            root = Path(tmp)
            source, out = root / "input", root / "output"
            source.mkdir(mode=0o700)
            out.mkdir(mode=0o700)
            rows = {table: [] for table in etl.MAP}

            def add(table, **values):
                rows[table].append({**dict.fromkeys(etl.MAP[table]["fields"]), **values})

            add("eapp_users_group", gid=1, code="GROUP-TEST", group_name="Synthetic group", level=1)
            add("eapp_users_group", gid=2, code="GROUP-BAD", group_name=None)
            add("eapp_users", id=1, gid=1, code="EMP-TEST", name="Synthetic employee", status=1)
            add("eapp_users", id=2, gid=2, code="EMP-BAD", name="Synthetic employee two")
            add("eapp_evaluations", eid=1, evaluation_name="Synthetic cycle", status=1)
            add("eapp_quiz_category", cid=1, category_name="Synthetic category")
            add("eapp_quiz_result", id=1, uid=1, eid=1, gid=1, score="101.2300")
            for table, items in rows.items():
                (source / (table + ".jsonl")).write_text(
                    "".join(json.dumps(r) + "\n" for r in items), encoding="utf-8")
            etl.run(source, out)
            result = native.run(out)
            self.assertEqual(6, result["native_rows"])
            self.assertEqual(1, result["tables"]["eapp_users"]["loaded"])
            self.assertEqual(1, result["tables"]["eapp_users"]["rejected"])
            self.assertEqual(1, result["tables"]["eapp_users_group"]["rejected"])
            self.assertEqual(13, len(result["unimplemented_source_tables"]))
            self.assertFalse(result["release_ready"])
            self.assertEqual(result, native.run(out))
            path = out / "native-rehearsal.sqlite"
            with closing(etl.read_db(path)) as db:
                self.assertEqual(("pending", None, 1), db.execute(
                    "SELECT state,password,password_reset_required FROM users").fetchone())
                self.assertEqual(("inactive",), db.execute("SELECT employment_status FROM employees").fetchone())
                self.assertEqual(("draft",), db.execute("SELECT state FROM evaluation_cycles").fetchone())
                self.assertEqual(6, db.execute("SELECT count(*) FROM legacy_id_maps").fetchone()[0])
                self.assertEqual(0, db.execute("SELECT count(*) FROM knowledge_results").fetchone()[0])
            with sqlite3.connect(path) as db:
                db.execute("UPDATE users SET state='active'")
            with self.assertRaises(native.Rejected):
                native.run(out)


if __name__ == "__main__":
    unittest.main()
