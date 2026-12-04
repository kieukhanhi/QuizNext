"""Offline synthetic migration rehearsal. No network or application DB connector."""
import argparse
import collections
import datetime
import decimal
import hashlib
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile

MAP = json.loads(Path(__file__).with_name("mapping.json").read_text(encoding="utf-8"))
LIMIT = 1024 * 1024
MAX_ROWS = 100_000
VERSION = "phase14-rehearsal-v1"
SCORES = {"score", "percentage"}
JSON_FIELDS = {"q_value", "quizze_cate", "a_value"}
LIST_JSON = {"eapp_passport_quizz": "gid"}
DATE_FIELDS = {"starting_day", "stopping_day", "start_day", "end_day", "datecomplete"}
DATE_TIME_FIELDS = {"starting_time", "ending_time", "last_response_time"}
REPO = Path(__file__).resolve().parents[2]


def canonical(value):
    return json.dumps(value, ensure_ascii=False, sort_keys=True, separators=(",", ":"), allow_nan=False)


def digest(value):
    return hashlib.sha256(canonical(value).encode("utf-8")).hexdigest()


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("duplicate JSON key")
        result[key] = value
    return result


def parse(raw):
    return json.loads(raw, object_pairs_hook=unique_object, parse_float=lambda s: s,
                      parse_constant=lambda _: (_ for _ in ()).throw(ValueError("nonfinite")))


def key_of(value):
    if isinstance(value, bool) or not isinstance(value, (int, str)):
        return None
    raw = str(value)
    if not re.fullmatch(r"[1-9][0-9]{0,18}", raw):
        return None
    return raw


def outside_repo(path):
    path = Path(path).resolve()
    if path == REPO or REPO in path.parents:
        raise ValueError("workspace must be outside repository")
    return path


def private_dir(path):
    # Reject symlinks before resolve(), including ancestor redirects.
    raw = Path(os.path.abspath(path))
    if any(p.is_symlink() for p in (raw, *raw.parents)):
        raise ValueError("symlink workspace forbidden")
    path = outside_repo(raw)
    if not path.is_dir():
        raise ValueError("create a private scratch directory first")
    if os.name == "posix" and path.stat().st_mode & 0o077:
        raise ValueError("workspace directory must be mode 0700")
    return path


def create_db(path):
    fd = os.open(path, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
    os.close(fd)
    conn = sqlite3.connect(path)
    conn.execute("PRAGMA foreign_keys=ON")
    return conn


def read_db(path):
    if not path.is_file() or path.is_symlink():
        raise ValueError("missing rehearsal database")
    private_dir(path.parent)
    if os.name == "posix" and path.stat().st_mode & 0o077:
        raise ValueError("rehearsal database must be private")
    return sqlite3.connect(path.as_uri() + "?mode=ro", uri=True)


def init(conn):
    conn.executescript("""
    CREATE TABLE manifest(version TEXT NOT NULL, snapshot_digest TEXT NOT NULL);
    CREATE TABLE staged(
      source_table TEXT NOT NULL, ordinal INTEGER NOT NULL, source_key TEXT NOT NULL,
      source_digest TEXT NOT NULL, payload TEXT NOT NULL, projection TEXT NOT NULL,
      targets TEXT NOT NULL, disposition TEXT NOT NULL
        CHECK(disposition IN ('candidate','archived','quarantined')),
      reasons TEXT NOT NULL, PRIMARY KEY(source_table, ordinal));
    CREATE INDEX staged_key ON staged(source_table, source_key);
    CREATE TABLE source_refs(
      source_table TEXT NOT NULL, ordinal INTEGER NOT NULL, field TEXT NOT NULL,
      target_table TEXT NOT NULL, target_key TEXT NOT NULL,
      PRIMARY KEY(source_table,ordinal,field),
      FOREIGN KEY(source_table,ordinal) REFERENCES staged(source_table,ordinal));
    """)


def validate(table, row):
    spec = MAP[table]
    reasons = []
    if set(row) != set(spec["fields"]):
        reasons.append("schema_mismatch")
    # No unknown field, credential, or nested object is copied to the ledger.
    if set(row) - set(spec["fields"]):
        raise ValueError("unexpected input field; redact credentials before export")
    if any(not isinstance(v, (str, int, type(None))) or isinstance(v, bool) for v in row.values()):
        raise ValueError("export scalar SQL values only")
    for field in SCORES & row.keys():
        val = row[field]
        if val is not None and (not isinstance(val, (str, int)) or
                                not re.fullmatch(r"[+-]?[0-9]+(?:\.[0-9]+)?", str(val)) or
                                len(str(val)) > 100):
            reasons.append("invalid_decimal:" + field)
        elif val is not None and not decimal.Decimal(str(val)).is_finite():
            reasons.append("invalid_decimal:" + field)
    for field in DATE_FIELDS | DATE_TIME_FIELDS:
        val = row.get(field)
        if val is None or val == "":
            continue
        try:
            if field in DATE_FIELDS:
                if not re.fullmatch(r"\d{4}-\d{2}-\d{2}", str(val)):
                    raise ValueError()
                datetime.date.fromisoformat(str(val))
            else:
                datetime.datetime.fromisoformat(str(val))
        except ValueError:
            reasons.append("invalid_date:" + field)
    for field in JSON_FIELDS | ({LIST_JSON[table]} if table in LIST_JSON else set()):
        val = row.get(field)
        if val is not None and val != "":
            try:
                if not isinstance(val, str) or not isinstance(parse(val), (list, dict)):
                    raise ValueError()
            except (ValueError, RecursionError):
                reasons.append("invalid_json:" + field)
    if table == "eapp_quiz_bank" and row.get("q_value"):
        try:
            opts = parse(row["q_value"])
            if not isinstance(opts, (list, dict)) or len(opts) != 4:
                reasons.append("option_count")
        except (ValueError, TypeError, RecursionError):
            pass
    if table == "eapp_quiz_exam" and row.get("gid"):
        if not all(key_of(x.strip()) for x in str(row["gid"]).split(",")):
            reasons.append("invalid_group_csv")
    if table == "eapp_passport_result" and str(row.get("time")) not in ("1", "2"):
        reasons.append("unknown_passport_period")
    if table in ("eapp_users", "eapp_users_group") and not str(row.get("code") or "").strip():
        reasons.append("missing_code")
    return reasons


def stage(conn, source):
    files = sorted(source.glob("*.jsonl"))
    if {p.stem for p in files} != set(MAP):
        raise ValueError("exactly 17 named JSONL files required, including empty tables")
    whole = hashlib.sha256()
    count = 0
    with conn:
        for path in files:
            if path.is_symlink() or not path.is_file():
                raise ValueError("nonregular or symlink input forbidden")
            table = path.stem
            spec = MAP[table]
            whole.update((table + "\n").encode())
            with path.open("rb") as stream:
                ordinal = 0
                while raw := stream.readline(LIMIT + 1):
                    ordinal += 1
                    count += 1
                    if len(raw) > LIMIT or count > MAX_ROWS:
                        raise ValueError("rehearsal size limit")
                    row = parse(raw.decode("utf-8"))
                    if not isinstance(row, dict):
                        raise ValueError("row must be object")
                    reasons = validate(table, row)
                    dh = digest(row)
                    pk = spec["key"]
                    key = key_of(row.get(pk)) if pk else dh + ":" + str(ordinal)
                    if key is None:
                        key = "invalid:" + str(ordinal)
                        reasons.append("invalid_source_key")
                    projection = {target: row.get(field) for field, target in spec["projection"].items()}
                    # Retain literal historical scores; never derive a combined score.
                    state = "quarantined" if reasons else ("archived" if not pk else "candidate")
                    conn.execute("INSERT INTO staged VALUES (?,?,?,?,?,?,?,?,?)",
                                 (table, ordinal, key, dh, canonical(row), canonical(projection),
                                  canonical(spec["targets"]), state, canonical(reasons)))
                    whole.update((dh + "\n").encode())
                    for field, target in spec["references"].items():
                        val = row.get(field)
                        if val not in (None, "", 0, "0"):
                            conn.execute("INSERT INTO source_refs VALUES (?,?,?,?,?)",
                                         (table, ordinal, field, target, key_of(val) or "!invalid"))
        for table, ordinal, reasons in conn.execute("""
            SELECT s.source_table,s.ordinal,s.reasons FROM staged s
            WHERE s.source_table != 'eapp_article' AND EXISTS
              (SELECT 1 FROM staged t WHERE t.source_table=s.source_table
               AND t.source_key=s.source_key AND t.ordinal!=s.ordinal)
        """).fetchall():
            quarantine(conn, table, ordinal, reasons, ["duplicate_source_key"])
        # Resolve every declared simple reference against unique, valid source rows.
        for table, ordinal, field, target, key in conn.execute("SELECT * FROM source_refs").fetchall():
            n = conn.execute("SELECT count(*) FROM staged WHERE source_table=? AND source_key=?",
                             (target, key)).fetchone()[0]
            if n != 1:
                reasons = conn.execute("SELECT reasons FROM staged WHERE source_table=? AND ordinal=?",
                                       (table, ordinal)).fetchone()[0]
                quarantine(conn, table, ordinal, reasons, ["unresolved_reference:" + field])
        for table in ("eapp_users", "eapp_users_group"):
            codes = collections.defaultdict(list)
            for ordinal, payload, reasons in conn.execute(
                    "SELECT ordinal,payload,reasons FROM staged WHERE source_table=?", (table,)):
                code = str(json.loads(payload).get("code") or "").strip().casefold()
                if code:
                    codes[code].append((ordinal, reasons))
            for rows in codes.values():
                if len(rows) > 1:
                    for ordinal, reasons in rows:
                        quarantine(conn, table, ordinal, reasons, ["duplicate_code"])
        # A Passport feedback must belong to the same employee as the submission.
        for ordinal, payload, reasons in conn.execute(
                "SELECT ordinal,payload,reasons FROM staged WHERE source_table='eapp_passport_feedback'").fetchall():
            row = json.loads(payload)
            matches = conn.execute("SELECT payload FROM staged WHERE source_table='eapp_passport_result' AND source_key=?",
                                   (key_of(row.get("rid")),)).fetchall()
            if len(matches) == 1 and key_of(row.get("uid")) != key_of(json.loads(matches[0][0]).get("uid")):
                quarantine(conn, "eapp_passport_feedback", ordinal, reasons, ["passport_owner_mismatch"])
        # Propagate quarantined dependency status until no remaining candidate points to it.
        while True:
            blocked = conn.execute("""
              SELECT DISTINCT s.source_table,s.ordinal,s.reasons
              FROM staged s JOIN source_refs r ON r.source_table=s.source_table AND r.ordinal=s.ordinal
              JOIN staged t ON t.source_table=r.target_table AND t.source_key=r.target_key
              WHERE s.disposition='candidate' AND t.disposition='quarantined'
            """).fetchall()
            if not blocked:
                break
            for table, ordinal, reasons in blocked:
                quarantine(conn, table, ordinal, reasons, ["quarantined_dependency"])
        conn.execute("INSERT INTO manifest VALUES (?,?)", (VERSION, whole.hexdigest()))


def quarantine(conn, table, ordinal, reasons, extra):
    conn.execute("UPDATE staged SET disposition='quarantined',reasons=? WHERE source_table=? AND ordinal=?",
                 (canonical(sorted(set(json.loads(reasons) + extra))), table, ordinal))


def reconcile(conn):
    if conn.execute("PRAGMA integrity_check").fetchall() != [("ok",)]:
        raise ValueError("database integrity failed")
    if conn.execute("PRAGMA foreign_key_check").fetchall():
        raise ValueError("foreign key check failed")
    manifest = conn.execute("SELECT version,snapshot_digest FROM manifest").fetchall()
    if len(manifest) != 1 or manifest[0][0] != VERSION:
        raise ValueError("invalid manifest")
    counts = {}
    whole = hashlib.sha256()
    ledger = hashlib.sha256()
    for table in sorted(MAP):
        whole.update((table + "\n").encode())
        buckets = dict.fromkeys(("candidate", "archived", "quarantined"), 0)
        for row in conn.execute("SELECT * FROM staged WHERE source_table=? ORDER BY ordinal", (table,)):
            _, ordinal, key, dh, payload, proj, targets, state, reasons = row
            if ordinal != sum(buckets.values()) + 1 or digest(json.loads(payload)) != dh:
                raise ValueError("row digest or ordinal mismatch")
            whole.update((dh + "\n").encode())
            ledger.update((canonical(row) + "\n").encode())
            buckets[state] += 1
        counts[table] = {"source": sum(buckets.values()), **buckets}
    if whole.hexdigest() != manifest[0][1]:
        raise ValueError("snapshot digest mismatch")
    if sum(v["source"] for v in counts.values()) != conn.execute("SELECT count(*) FROM staged").fetchone()[0]:
        raise ValueError("unexpected table")
    for row in conn.execute("SELECT * FROM source_refs ORDER BY source_table,ordinal,field"):
        ledger.update((canonical(row) + "\n").encode())
    return {"mapping_version": VERSION, "tables": counts,
            "snapshot_digest": whole.hexdigest(), "ledger_digest": ledger.hexdigest(),
            "operational_rows_loaded": 0,
            "release_ready": False, "scope": "synthetic staging only"}


def run(source, workspace):
    source = private_dir(source)
    workspace = private_dir(workspace)
    if source == workspace or source in workspace.parents or workspace in source.parents:
        raise ValueError("separate input and output required")
    # Each rerun rebuilds a new isolated file; identical input must yield same ledger.
    path = workspace / "rehearsal.sqlite"
    with tempfile.TemporaryDirectory(dir=workspace) as tmp:
        scratch = Path(tmp) / "candidate.sqlite"
        conn = create_db(scratch)
        try:
            init(conn)
            stage(conn, source)
            result = reconcile(conn)
        finally:
            conn.close()
        if path.exists():
            from contextlib import closing
            with closing(read_db(path)) as old:
                if reconcile(old) != result:
                    raise ValueError("existing rehearsal differs; use new workspace")
        else:
            os.link(scratch, path)
    return result


def backup_restore(workspace):
    workspace = private_dir(workspace)
    source = workspace / "rehearsal.sqlite"
    src = read_db(source)
    try:
        expected = reconcile(src)
        for name in ("backup.sqlite", "restored.sqlite"):
            dst = create_db(workspace / name)
            try:
                src.backup(dst)
                if reconcile(dst) != expected:
                    raise ValueError("backup or restore mismatch")
            finally:
                dst.close()
            src.close()
            src = read_db(workspace / name)
    finally:
        src.close()
    return {"backup_restore": "PASS", "ledger_digest": expected["ledger_digest"]}


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=["stage", "verify", "restore-drill"])
    parser.add_argument("--workspace", required=True)
    parser.add_argument("--source")
    parser.add_argument("--synthetic-only", required=True, action="store_true")
    args = parser.parse_args()
    try:
        if args.operation == "stage":
            if not args.source:
                raise ValueError("source required")
            result = run(args.source, args.workspace)
        elif args.operation == "verify":
            with read_db(private_dir(args.workspace) / "rehearsal.sqlite") as conn:
                result = reconcile(conn)
        else:
            result = backup_restore(args.workspace)
        # Public CI only uses generated synthetic fixtures. Never print row values.
        print(canonical(result))
        return 0
    except (OSError, ValueError, sqlite3.Error, UnicodeError, RecursionError):
        print("Rehearsal rejected; inspect synthetic inputs and private workspace.", file=sys.stderr)
        return 1


if __name__ == "__main__":
    sys.exit(main())
