"""Paired synthetic SQLite/source backup & restore. No production support.

The caller must stop writes and freeze original files before a drill. Backups
contain unencrypted synthetic data; never supply real records. SHA-256 detects
accidental modification, not an authenticated signature against a malicious admin.
"""
import argparse
import hashlib
import json
import os
from pathlib import Path
import shutil
import sqlite3
import subprocess
import sys
import time
from contextlib import closing

import native_load as native
import rehearsal as stage
import reconcile_migration as rec

VERSION = "quiznext-synthetic-backup-v1"
DBS = ("rehearsal.sqlite", "native-rehearsal.sqlite")
FILES = tuple("input/" + t + ".jsonl" for t in sorted(stage.MAP)) + tuple("output/" + n for n in DBS)


def check(condition, code):
    if not condition:
        raise rec.Mismatch(code)


def new_root(destination, forbidden):
    # Destination name is supplied by the caller, not by an archive manifest.
    raw = Path(os.path.abspath(destination))
    parent = stage.private_dir(raw.parent)
    path = parent / raw.name
    check(not any(path == p or path in p.parents or p in path.parents for p in forbidden),
          "backup_destination_overlaps")
    path.mkdir(mode=0o700)  # exclusive; existing files or symlinks rejected
    return path


def regular(path):
    check(path.is_file() and not path.is_symlink(), "backup_nonregular_file")
    return path


def checksum(path):
    h = hashlib.sha256()
    with regular(path).open("rb") as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b""):
            h.update(block)
    return {"sha256": h.hexdigest(), "bytes": path.stat().st_size}


def copy_private(source, target):
    with regular(source).open("rb") as src:
        fd = os.open(target, os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        with os.fdopen(fd, "wb") as dst:
            shutil.copyfileobj(src, dst, 1024 * 1024)


def sqlite_backup(source, target):
    with closing(stage.read_db(source)) as src, closing(stage.create_db(target)) as dst:
        src.backup(dst, pages=256)
        check(dst.execute("PRAGMA integrity_check").fetchall() == [("ok",)], "backup_integrity")
        check(not dst.execute("PRAGMA foreign_key_check").fetchall(), "backup_foreign_keys")


def evidence(report):
    return {k: report[k] for k in ("snapshot_digest", "native_digest", "totals", "mapping_version")}


def create(source, workspace, destination):
    source, workspace = stage.private_dir(source), stage.private_dir(workspace)
    started = time.monotonic()
    expected = evidence(rec.audit(source, workspace))
    root = new_root(destination, (source, workspace))
    try:
        for sub in ("input", "output"):
            (root / sub).mkdir(mode=0o700)
        for table in sorted(stage.MAP):
            name = table + ".jsonl"
            copy_private(source / name, root / "input" / name)
        for name in DBS:
            sqlite_backup(workspace / name, root / "output" / name)
        actual = evidence(rec.audit(root / "input", root / "output"))
        check(actual == expected, "backup_reconciliation_mismatch")
        # Re-read original inputs after copy to catch concurrent changes in
        # tracked data. This is not a replacement for the offline write freeze.
        check(evidence(rec.audit(source, workspace)) == expected, "backup_source_changed")
        files = {name: checksum(root / name) for name in FILES}
        manifest = {"version": VERSION, "scope": "synthetic_only", "evidence": actual,
                    "files": files, "release_ready": False}
        fd = os.open(root / "manifest.json", os.O_CREAT | os.O_EXCL | os.O_WRONLY, 0o600)
        with os.fdopen(fd, "w", encoding="utf-8") as stream:
            stream.write(stage.canonical(manifest) + "\n")
        return {"backup": "PASS", "files": len(files), "bytes": sum(f["bytes"] for f in files.values()),
                "elapsed_seconds": round(time.monotonic()-started, 3), "release_ready": False}
    except BaseException:
        shutil.rmtree(root)
        raise


def validate_bundle(bundle):
    root = stage.private_dir(bundle)
    check({p.name for p in root.iterdir()} == {"input", "output", "manifest.json"}, "backup_file_set")
    for sub in ("input", "output"):
        stage.private_dir(root / sub)
        expected = {Path(f).name for f in FILES if f.startswith(sub + "/")}
        check({p.name for p in (root / sub).iterdir()} == expected, "backup_file_set")
    manifest_path = regular(root / "manifest.json")
    check(manifest_path.stat().st_size <= 65536, "backup_manifest_limit")
    manifest = stage.parse(manifest_path.read_text(encoding="utf-8"))
    check(isinstance(manifest, dict) and manifest.get("version") == VERSION
          and manifest.get("scope") == "synthetic_only" and manifest.get("release_ready") is False
          and isinstance(manifest.get("files"), dict) and set(manifest["files"]) == set(FILES),
          "backup_manifest_invalid")
    for name in FILES:
        check(checksum(root / name) == manifest["files"][name], "backup_checksum_mismatch")
    return root, manifest


def restore(bundle, destination):
    started = time.monotonic()
    root, manifest = validate_bundle(bundle)
    restored = new_root(destination, (root,))
    try:
        for sub in ("input", "output"):
            (restored / sub).mkdir(mode=0o700)
        for name in FILES:
            copy_private(root / name, restored / name)
            check(checksum(restored / name) == manifest["files"][name], "restore_checksum_mismatch")
        check(evidence(rec.audit(restored / "input", restored / "output")) == manifest["evidence"],
              "restore_reconciliation_mismatch")
        # Files are verified again after replay to detect unexpected writes.
        for name in FILES:
            check(checksum(restored / name) == manifest["files"][name], "restore_file_changed")
        return {"restore": "PASS", "files": len(FILES), "elapsed_seconds": round(time.monotonic()-started, 3),
                "release_ready": False}
    except BaseException:
        shutil.rmtree(restored)
        raise


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("operation", choices=("backup", "restore"))
    parser.add_argument("--synthetic-only", required=True, action="store_true")
    parser.add_argument("--source")
    parser.add_argument("--workspace")
    parser.add_argument("--bundle")
    parser.add_argument("--destination", required=True)
    args = parser.parse_args()
    try:
        if args.operation == "backup" and args.source and args.workspace:
            result = create(args.source, args.workspace, args.destination)
        elif args.operation == "restore" and args.bundle:
            result = restore(args.bundle, args.destination)
        else:
            raise ValueError("required arguments")
        print(stage.canonical(result))
        return 0
    except (OSError, ValueError, TypeError, KeyError, sqlite3.Error, subprocess.SubprocessError):
        print(stage.canonical({"status":"FAIL", "reason":"backup_or_restore_rejected", "release_ready":False}))
        return 1


if __name__ == "__main__":
    sys.exit(main())
