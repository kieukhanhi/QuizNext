# 14.9.2 — Local SQL intake (Laragon only)

This intake is separate from the synthetic rehearsal and is not a native loader.
No deployment, operational DB connection, Laravel command, network request or user/account update.
The previous 14.9.1 analysis is accepted; PR #15 remains unmerged. No production acceptance.

## Windows CMD / Laragon Terminal

Install Python 3.12+ if unavailable (standard library only). Keep the SQL and staging outside C:\laragon\www, outside Git and any served or synced directory. Use a private NTFS directory with access restricted to your Windows account; the tool does not configure Windows ACLs or encrypt files. Do not use a shared computer unless authorized.

```cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 --version
mkdir C:\QuizNext-private
mkdir C:\QuizNext-private\stage-01
```

Copy the original SQL to C:\QuizNext-private\danhgia_nangluc.sql manually (do not put it in Git).

```cmd
py -3 tools\migration\local_sql_intake.py dry-run --source "C:\QuizNext-private\danhgia_nangluc.sql"
py -3 tools\migration\local_sql_intake.py stage --source "C:\QuizNext-private\danhgia_nangluc.sql" --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_sql_intake.py verify --workspace "C:\QuizNext-private\stage-01"
```

Dry-run uses in-memory SQLite; stage publishes a new local-intake.sqlite exclusively (requires hardlink-capable filesystem such as NTFS); verify opens read-only. Reruns require a new directory. No application .env, database/database.sqlite or admin changed. No production data, dump, generated JSONL or staging files in CI or Git. No source SQL is executed; INSERT literals only, DDL/SET/comments inert. Strict supported subset, UTF-8, 17 CREATE definitions, exact INSERT field set (including legacy password for users), semicolon terminator. Unsupported format fails closed. No general MySQL parser; SQL mode variants, hex/blob literals and arbitrary schema drift not supported. Numeric lexemes remain strings, zero dates remain unchanged. Limits: 128 MiB, 100000 rows, 2 MiB per quoted value. Direct credential/contact/tracking columns omitted (password, email, phone, address, ip_address, browser); free text can still contain sensitive data. Staging is NOT anonymized. No raw values in console summaries. Manifest records source SHA256 privately; payload digests are over projected rows, not original unredacted rows. Integrity checks are not signatures or proof against intentional tampering.

Report counts all 17 source tables, invalid/duplicate keys and unresolved declared simple PK references (not complex group lists or manager-code links). Preserve duplicates and unresolved rows; no deduplication or business decisions. Later phases must resolve codes, organization, roles, dates, media, scores and statuses. No native load, no official formula, no production readiness. Expected source totals should be checked locally against accepted 14.9.1 report, not hardcoded into CI.

## Acceptance

- Synthetic tests discoverable by existing core CI; no real fixtures or production data.
- Verify dry-run creates no persistent output, stage cannot overwrite, verify detects row tampering.
- Owner runs the three commands on Laragon and compares aggregate totals. Share only aggregate console report, not SQL/staging.
- Stop before 14.9.3 pending owner acceptance. Existing Phase 14 PR remains draft/unmerged.
