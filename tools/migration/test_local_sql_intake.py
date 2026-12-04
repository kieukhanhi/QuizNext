"""Only generated SQL: never read a real dump in CI."""
from contextlib import closing
import json
from pathlib import Path
import sqlite3
import tempfile
import unittest
import local_sql_intake as m

Q = chr(96)
def ident(s):
    return Q + s + Q

def dump(rows=(), suffix=""):
    parts = ["-- synthetic fixture\nSET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";",
             "/*!40101 SET NAMES utf8mb4 */;"]
    for table in m.MAP:
        parts.append("CREATE TABLE " + ident(table) + " (" + ident(m.KEYS[table]) + " int);")
    for table, data in rows:
        fields = m.MAP[table]["fields"] + (["password"] if table == "eapp_users" else [])
        vals = [data.get(f, "NULL") for f in fields]
        parts.append("INSERT INTO " + ident(table) + " (" + ",".join(map(ident, fields))
                     + ") VALUES (" + ",".join(vals) + ");")
    return "\n".join(parts) + suffix

class IntakeTests(unittest.TestCase):
    def test_literals_redaction_and_refs(self):
        rows = [
            ("eapp_users_group", {"gid":"1","group_name":"'Nhóm thử'"}),
            ("eapp_users", {"id":"2","gid":"1","name":r"'O\'Brien; -- chữ\nDòng ''hai'''",
                            "password":"'never-store-secret'","email":"'test@example.invalid'"}),
            ("eapp_quiz_result", {"id":"3","uid":"2","eid":"99","score":"12.340000"}),
            ("eapp_quiz_result", {"id":"3","uid":"2","eid":"99","score":"0"}),
        ]
        with closing(sqlite3.connect(":memory:")) as db:
            report = m.intake(dump(rows), db, "fixture")
            self.assertEqual(report["rows"], 4)
            self.assertEqual(report["duplicate_key_excess"], 1)
            self.assertEqual(report["unresolved_simple_refs"], {"eapp_quiz_result.eid":2})
            payload = db.execute("SELECT payload FROM intake_rows WHERE source_table='eapp_users'").fetchone()[0]
            self.assertEqual(json.loads(payload)["name"], "O'Brien; -- chữ\nDòng 'hai'")
            self.assertNotIn("never-store-secret",payload)
            self.assertNotIn("email",json.loads(payload))
            self.assertNotIn("password",json.loads(payload))
            score = json.loads(db.execute("SELECT payload FROM intake_rows WHERE source_table='eapp_quiz_result' ORDER BY ordinal").fetchone()[0])
            self.assertEqual(score["score"],"12.340000")
            db.execute("UPDATE intake_rows SET payload='{}' WHERE source_table='eapp_users'")
            with self.assertRaises(m.IntakeError):
                m.verify(db)

    def test_multirow_and_column_reordering(self):
        table = "eapp_quiz_category"
        header = "INSERT INTO " + ident(table) + " (" + ",".join(map(ident, ["status","category_name","cid"])) + ") VALUES "
        sql = dump(suffix="\n" + header + "(1,'Alpha; (comma,)',2),(0,'Beta',3);")
        with closing(sqlite3.connect(":memory:")) as db:
            report = m.intake(sql,db,"fixture")
            self.assertEqual(report["tables"][table],2)
            self.assertEqual(report["insert_statements"],1)

    def test_reject_unsupported(self):
        variants = [dump(suffix="\nDROP TABLE x;"), dump(suffix="\nSELECT 1;"),
                    dump([("eapp_users", {"id":"NOW()"})]), dump(suffix="\nSET x='unterminated"),
                    dump().replace(ident("eapp_article"),ident("unknown")),
                    dump([("eapp_users", {"id":"1","name":r"'invalid\q'"})])]
        for sql in variants:
            with self.subTest(case=variants.index(sql)), closing(sqlite3.connect(":memory:")) as db:
                with self.assertRaises(m.IntakeError):
                    m.intake(sql,db,"fixture")

    def test_dry_stage_verify_and_exclusive(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            src = folder / "fixture.sql"
            src.write_text(dump([("eapp_users",{"id":"1"})]),encoding="utf-8")
            before = src.read_bytes()
            self.assertEqual(m.run("dry-run",src)["rows"],1)
            self.assertEqual(list(folder.iterdir()),[src])
            m.run("stage",src,folder)
            path = folder / "local-intake.sqlite"
            original = path.read_bytes()
            self.assertEqual(m.run("verify",workspace=folder)["rows"],1)
            with self.assertRaises(m.IntakeError):
                m.run("stage",src,folder)
            self.assertEqual(path.read_bytes(),original)
            self.assertEqual(src.read_bytes(),before)

    def test_failed_stage_leaves_no_output(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            src = folder / "fixture.sql"
            src.write_text(dump(suffix="\nDELETE FROM x;"),encoding="utf-8")
            with self.assertRaises(m.IntakeError):
                m.run("stage",src,folder)
            self.assertEqual(list(folder.iterdir()),[src])

    def test_repo_path_rejected(self):
        with self.assertRaises(m.IntakeError):
            m.private_path(m.ROOT,directory=True)

if __name__ == "__main__":
    unittest.main()
