"""Synthetic only, no real dump or application DB."""
from contextlib import closing
from pathlib import Path
import sqlite3
import tempfile
import unittest

import local_sql_intake as intake
import local_catalog as catalog
import local_employees as emp
from test_local_sql_intake import dump


def fixture(folder):
    def user(id, code, **extra):
        return ("eapp_users", {"id":str(id), "gid":"1","code":"'"+code+"'",
              "name":"'Synthetic "+str(id)+"'","title":"'TL'","status":"'working'",
              "password":"'never-import'","email":"'test@example.invalid'", **extra})
    rows = [
        ("eapp_users_group", {"gid":"1","code":"'GROUP'","group_name":"'Test group'"}),
        user(1,"AAA",code_team_leader="' bbb '",code_sales_sup="'AAA'",code_rsm="'missing'",
             starting_day="'2017-01-01 12:30:00'",stopping_day="'0000-00-00 00:00:00'"),
        user(2,"BBB",code_team_leader="'CCC'"),
        user(3,"CCC",code_team_leader="'BBB'"),
        user(4,"DDD",gid="99"),
        user(5,"ADMIN",title="NULL"),
        user(6,"DUP"),user(7,"dup"),
    ]
    src = folder / "fixture.sql"
    src.write_text(dump(rows),encoding="utf-8")
    intake.run("stage",src,folder)
    catalog.run("stage",folder)


class EmployeeTests(unittest.TestCase):
    def test_two_pass_and_reconciliation(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder = Path(tmp)
            fixture(folder)
            old = {p.name:p.read_bytes() for p in folder.iterdir()}
            report = emp.run("dry-run",folder)
            self.assertEqual(report["source_employees"],7)
            self.assertEqual(report["employees_prepared"],4)
            self.assertEqual(report["employees_quarantined"],3)
            self.assertEqual(report["group_links"],4)
            self.assertEqual(report["position_links"],3)
            self.assertEqual(report["accounts_pending_preview"],3)
            self.assertEqual(report["manager_links_prepared"],1)
            self.assertEqual(report["manager_issues"],{
                "code_team_leader:cyclic_relationship":2,
                "code_sales_sup:self_reference":1,"code_rsm:unresolved_manager":1})
            self.assertFalse((folder/"employee-preview.sqlite").exists())
            self.assertEqual(emp.run("stage",folder),report)
            self.assertEqual(emp.run("verify",folder),report)
            path = folder/"employee-preview.sqlite"
            snapshot = path.read_bytes()
            for name, data in old.items():
                self.assertEqual((folder/name).read_bytes(),data)
            with self.assertRaises(intake.IntakeError):
                emp.run("stage",folder)
            self.assertEqual(path.read_bytes(),snapshot)
            with closing(sqlite3.connect(path)) as db:
                self.assertEqual(db.execute("PRAGMA foreign_key_check").fetchall(),[])
                self.assertEqual(db.execute("SELECT started_on,ended_on FROM employee_candidates WHERE code='AAA'").fetchone(),("2017-01-01",None))
                self.assertEqual(db.execute("SELECT e.code,m.code FROM manager_candidates r JOIN employee_candidates e ON e.id=r.employee_id JOIN employee_candidates m ON m.id=r.manager_id").fetchall(),[("AAA","BBB")])
                self.assertEqual(db.execute("SELECT count(*) FROM account_candidates WHERE login='admin'").fetchone()[0],0)
                self.assertNotIn(b"never-import",snapshot)
                db.execute("UPDATE employee_candidates SET full_name='changed'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                emp.run("verify",folder)

    def test_catalog_required_and_tamper(self):
        with tempfile.TemporaryDirectory() as tmp:
            folder=Path(tmp)
            fixture(folder)
            with closing(sqlite3.connect(folder/"catalog-preview.sqlite")) as db:
                db.execute("UPDATE group_candidates SET name='changed'")
                db.commit()
            with self.assertRaises(intake.IntakeError):
                emp.run("stage",folder)
            self.assertFalse((folder/"employee-preview.sqlite").exists())

    def test_cross_relation_cycle_and_long_chain(self):
        edges=[(i,i+1,"a") for i in range(1,5000)]
        edges.append((5000,4999,"b"))
        self.assertEqual(emp.cyclic_edges(range(1,5001),edges),{(4999,5000,"a"),(5000,4999,"b")})

    def test_invalid_dates(self):
        self.assertEqual(emp.date_value("2017-02-30"),(None,True))
        self.assertEqual(emp.date_value("0000-00-00"),(None,False))
        self.assertEqual(emp.date_value("2017-05-09"),("2017-05-09",False))

if __name__ == "__main__":
    unittest.main()
