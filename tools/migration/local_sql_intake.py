"""Read-only phpMyAdmin dump intake for local UAT. Never execute source SQL."""
import argparse
from collections import Counter
import hashlib
import json
import os
from pathlib import Path
import re
import sqlite3
import sys
import tempfile

ROOT = Path(__file__).resolve().parents[2]
MAP = json.loads(Path(__file__).with_name("mapping.json").read_text(encoding="utf-8"))
VERSION = "local-sql-intake-v1"
MAX_BYTES = 128 * 1024 * 1024
MAX_ROWS = 100000
MAX_VALUE = 2 * 1024 * 1024
# Drop direct credentials/contact and tracking identifiers, not arbitrary free-text PII.
DROP = {"password", "email", "phone", "address", "ip_address", "browser"}
KEYS = {t: (s["key"] or "id") for t, s in MAP.items()}
TOKEN = re.compile(r"(?P<space>\s+)|(?P<comment>--(?=\s)[^\r\n]*|\#[^\r\n]*|/\*[\s\S]*?\*/)|(?P<string>'(?:\\[\s\S]|''|[^'\\])*')|(?P<double>\"(?:\\[\s\S]|\"\"|[^\"\\])*\")|(?P<ident>" + chr(96) + r"[A-Za-z0-9_]+" + chr(96) + r")|(?P<number>[+-]?[0-9]+(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?)|(?P<word>[A-Za-z_][A-Za-z_0-9]*)|(?P<symbol>[(),;=.+@*/:-])")
ESC = {"0": "\0", "b": "\b", "n": "\n", "r": "\r", "t": "\t", "Z": "\x1a",
       "'": "'", '"': '"', "\\": "\\", "%": "\\%", "_": "\\_"}
PK = re.compile(r"[1-9][0-9]{0,18}\Z")


class IntakeError(ValueError):
    pass


def canonical(obj):
    return json.dumps(obj, ensure_ascii=False, sort_keys=True, separators=(",", ":"), allow_nan=False)


def digest(obj):
    return hashlib.sha256(canonical(obj).encode("utf-8")).hexdigest()


def tokens(sql):
    pos = 0
    while pos < len(sql):
        match = TOKEN.match(sql, pos)
        if match is None:
            raise IntakeError("unsupported SQL token at character " + str(pos))
        pos = match.end()
        if match.lastgroup not in ("space", "comment"):
            yield match.lastgroup, match.group()


def statements(sql):
    statement = []
    for token in tokens(sql):
        if token == ("symbol", ";"):
            if statement:
                yield statement
            statement = []
        else:
            statement.append(token)
    if statement:
        raise IntakeError("unterminated SQL statement")


def unquote(raw):
    if len(raw) > MAX_VALUE:
        raise IntakeError("SQL value exceeds size limit")
    def decode(m):
        if m[0] == "''":
            return "'"
        c = m[0][1]
        if c not in ESC:
            raise IntakeError("unsupported SQL string escape")
        return ESC[c]
    return re.sub(r"\\[\s\S]|''", decode, raw[1:-1])


def parse_rows(stmt):
    i = 0
    def take(kind=None, value=None):
        nonlocal i
        if i >= len(stmt):
            raise IntakeError("truncated INSERT")
        k, v = stmt[i]
        i += 1
        if (kind and k != kind) or (value and v.upper() != value):
            raise IntakeError("unsupported INSERT syntax")
        return k, v
    def ident():
        return take("ident")[1][1:-1]
    take("word", "INSERT")
    take("word", "INTO")
    table = ident()
    if table not in MAP:
        raise IntakeError("table outside allowlist")
    take("symbol", "(")
    fields = [ident()]
    while i < len(stmt) and stmt[i] == ("symbol", ","):
        take()
        fields.append(ident())
    take("symbol", ")")
    expected = set(MAP[table]["fields"]) | ({"password"} if table == "eapp_users" else set())
    if len(fields) != len(set(fields)) or set(fields) != expected:
        raise IntakeError("unsupported column set in " + table)
    take("word", "VALUES")
    while True:
        take("symbol", "(")
        row = {}
        for index, field in enumerate(fields):
            if index:
                take("symbol", ",")
            k, v = take()
            if k == "string":
                value = unquote(v)
            elif k == "number":
                # Numeric lexemes are strings: no float conversion or rounding.
                if len(v) > 100:
                    raise IntakeError("numeric literal too long")
                value = v
            elif k == "word" and v.upper() == "NULL":
                value = None
            else:
                raise IntakeError("nonliteral INSERT value")
            if field not in DROP:
                row[field] = value
        take("symbol", ")")
        yield table, row
        if i == len(stmt):
            break
        take("symbol", ",")


def plain_path(path):
    raw = Path(os.path.abspath(path))
    for p in (raw, *raw.parents):
        if p.is_symlink() or getattr(p, "is_junction", lambda: False)():
            raise IntakeError("symlink or junction path forbidden")
    return raw.resolve()


def private_path(path, directory=False):
    p = plain_path(path)
    # ROOT.parent is Laragon www in the documented installation.
    if p == ROOT.parent or ROOT.parent in p.parents:
        raise IntakeError("use a private path outside the repository and its parent")
    if any(part.casefold() in ("www", "htdocs", "public_html", ".git") for part in p.parts):
        raise IntakeError("webroot or git path forbidden")
    if directory:
        if not p.is_dir():
            raise IntakeError("create a private workspace first")
        if os.name == "posix" and p.stat().st_mode & 0o077:
            raise IntakeError("workspace permissions must be 0700")
    elif not p.is_file() or p.suffix.lower() != ".sql":
        raise IntakeError("input must be a regular .sql file")
    return p


def load_file(path):
    p = private_path(path)
    with p.open("rb") as f:
        raw = f.read(MAX_BYTES + 1)
    if len(raw) > MAX_BYTES:
        raise IntakeError("input exceeds size limit")
    return raw.decode("utf-8-sig"), hashlib.sha256(raw).hexdigest()


def intake(sql, db, input_sha):
    db.execute("PRAGMA temp_store=MEMORY")
    db.executescript("""
    CREATE TABLE intake_manifest(version TEXT NOT NULL, input_sha256 TEXT NOT NULL, rows INTEGER NOT NULL);
    CREATE TABLE intake_rows(
      source_table TEXT NOT NULL, ordinal INTEGER NOT NULL, source_key TEXT,
      payload TEXT NOT NULL, payload_sha256 TEXT NOT NULL,
      PRIMARY KEY(source_table,ordinal));
    CREATE INDEX intake_key ON intake_rows(source_table,source_key);
    """)
    counts = dict.fromkeys(MAP, 0)
    seen = set()
    total = 0
    inserts = 0
    with db:
        for stmt in statements(sql):
            prefix = [v.upper() if k == "word" else v for k, v in stmt[:3]]
            if prefix[0] == "INSERT":
                inserts += 1
                for table, row in parse_rows(stmt):
                    if table not in seen:
                        raise IntakeError("INSERT before table definition")
                    total += 1
                    if total > MAX_ROWS:
                        raise IntakeError("row limit exceeded")
                    counts[table] += 1
                    key = row.get(KEYS[table])
                    key = key if isinstance(key, str) and PK.fullmatch(key) else None
                    db.execute("INSERT INTO intake_rows VALUES(?,?,?,?,?)",
                               (table, counts[table], key, canonical(row), digest(row)))
            elif prefix[:2] == ["CREATE", "TABLE"] or prefix[:2] == ["ALTER", "TABLE"]:
                if len(stmt) < 3 or stmt[2][0] != "ident" or stmt[2][1][1:-1] not in MAP:
                    raise IntakeError("DDL outside allowlist")
                table = stmt[2][1][1:-1]
                if prefix[0] == "CREATE":
                    if table in seen:
                        raise IntakeError("duplicate table definition")
                    seen.add(table)
                elif table not in seen:
                    raise IntakeError("ALTER before table definition")
            elif prefix[0] == "SET":
                # Never execute SET or any other source statement; metadata only.
                continue
            else:
                raise IntakeError("unsupported SQL statement")
        if seen != set(MAP):
            raise IntakeError("expected exactly 17 table definitions")
        db.execute("INSERT INTO intake_manifest VALUES(?,?,?)", (VERSION, input_sha, total))
    return verify(db, inserts)


def verify(db, inserts=None):
    if db.execute("PRAGMA integrity_check").fetchall() != [("ok",)]:
        raise IntakeError("staging integrity check failed")
    manifest = db.execute("SELECT * FROM intake_manifest").fetchall()
    if len(manifest) != 1 or manifest[0][0] != VERSION:
        raise IntakeError("invalid staging manifest")
    counts = dict.fromkeys(MAP, 0)
    for table, ordinal, key, payload, checksum in db.execute(
            "SELECT * FROM intake_rows ORDER BY source_table,ordinal"):
        if table not in MAP:
            raise IntakeError("unexpected staged table")
        counts[table] += 1
        row = json.loads(payload)
        expected = set(MAP[table]["fields"]) - DROP
        if (ordinal != counts[table] or set(row) != expected or digest(row) != checksum
                or any(v is not None and not isinstance(v, str) for v in row.values())):
            raise IntakeError("staging row verification failed")
        raw_key = row.get(KEYS[table])
        expected_key = raw_key if isinstance(raw_key, str) and PK.fullmatch(raw_key) else None
        if key != expected_key:
            raise IntakeError("staging key verification failed")
    if sum(counts.values()) != manifest[0][2]:
        raise IntakeError("staging count mismatch")
    invalid = db.execute("SELECT count(*) FROM intake_rows WHERE source_key IS NULL").fetchone()[0]
    duplicate = db.execute("""SELECT coalesce(sum(n-1),0) FROM
        (SELECT count(*) n FROM intake_rows WHERE source_key IS NOT NULL
         GROUP BY source_table,source_key HAVING count(*)>1)""").fetchone()[0]
    # Only simple declared PK references are checked here. No business conversion.
    missing = Counter()
    keys = Counter((t, k) for t, k in db.execute(
        "SELECT source_table,source_key FROM intake_rows WHERE source_key IS NOT NULL"))
    for table, payload in db.execute("SELECT source_table,payload FROM intake_rows"):
        row = json.loads(payload)
        for field, target in MAP[table]["references"].items():
            val = row.get(field)
            if val not in (None, "", "0") and keys[target, val] != 1:
                missing[table + "." + field] += 1
    report = {"scope": "local intake only", "version": VERSION, "tables": counts,
              "rows": sum(counts.values()), "invalid_keys": invalid,
              "duplicate_key_excess": duplicate, "unresolved_simple_refs": dict(missing),
              "operational_rows_loaded": 0, "release_ready": False}
    if inserts is not None:
        report["insert_statements"] = inserts
    return report


def run(operation, source=None, workspace=None):
    if operation == "verify":
        folder = private_path(workspace, directory=True)
        path = plain_path(folder / "local-intake.sqlite")
        if not path.is_file():
            raise IntakeError("staging file missing")
        with __import__("contextlib").closing(sqlite3.connect(path.as_uri() + "?mode=ro", uri=True)) as db:
            return verify(db)
    sql, sha = load_file(source)
    if operation == "dry-run":
        with __import__("contextlib").closing(sqlite3.connect(":memory:")) as db:
            return intake(sql, db, sha)
    folder = private_path(workspace, directory=True)
    target = folder / "local-intake.sqlite"
    if target.exists() or target.is_symlink():
        raise IntakeError("staging already exists; use a new workspace")
    with tempfile.TemporaryDirectory(dir=folder) as tmp:
        path = Path(tmp) / "intake.sqlite"
        fd = os.open(path, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        os.close(fd)
        with __import__("contextlib").closing(sqlite3.connect(path)) as db:
            result = intake(sql, db, sha)
        # Atomic exclusive publish; never replace even in a race.
        os.link(path, target)
    return result


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=["dry-run", "stage", "verify"])
    parser.add_argument("--source")
    parser.add_argument("--workspace")
    args = parser.parse_args()
    if ((args.operation != "verify" and not args.source)
            or (args.operation != "dry-run" and not args.workspace)
            or (args.operation == "dry-run" and args.workspace)
            or (args.operation == "verify" and args.source)):
        parser.error("dry-run requires source only; stage requires both; verify requires workspace only")
    try:
        print(canonical(run(args.operation, args.source, args.workspace)))
    except IntakeError as exc:
        print("Intake rejected: " + str(exc), file=sys.stderr)
        return 2
    except (OSError, UnicodeError, sqlite3.Error, ValueError, RecursionError):
        # No payloads, raw SQL, paths or exception details in logs.
        print("Intake failed: file, encoding, storage or format error", file=sys.stderr)
        return 2
    return 0


if __name__ == "__main__":
    sys.exit(main())
