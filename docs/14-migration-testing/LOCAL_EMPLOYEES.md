# 14.9.4 — Local employee and manager preparation

This is an isolated candidate import, not a write into the existing Laravel SQLite. No changes to application accounts, admin, permissions, .env, production, legacy Quiz or scoring. PR #15 remains unmerged. Owner requested continuation, previous technical CI passed; Windows UAT is still unverified.

## Windows Laragon CMD
Use the private workspace already containing local-intake.sqlite and catalog-preview.sqlite (see 14.9.2/3). Keep it outside any repository or web root, restrict NTFS ACLs. No real data uploaded to GitHub.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 tools\migration\local_employees.py dry-run --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_employees.py stage --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_employees.py verify --workspace "C:\QuizNext-private\stage-01"
~~~

Dry-run opens input read-only, no persistent output. Stage creates employee-preview.sqlite exclusively; never overwrites. Verify recomputes the source and checks each row, FK and integrity. Requires NTFS hardlink support. Data remains private, not anonymized or encrypted; share aggregate reports only.

## Mapping and gates
- First verify original intake and previous catalog against one another. Allocate independent preview group/position/employee IDs; legacy gid/uid are crosswalk keys, not native IDs.
- Employee code trim + uppercase; duplicate normalized codes/keys, invalid names or absent/unresolved groups quarantined. Title exact trimmed match to position; missing titles noted, location retained separately; org_unit_id NULL pending approved map.
- Dates parse date or legacy datetime; zero/empty dates become NULL; invalid or reversed dates recorded, not invented. Source raw status remains available, target candidate inactive until approved. No source contact, passport, notes or passwords copied into employee preview.
- Account candidates pending/reset required, no password/email/token or role grant; reserve admin, flag too-short codes. Actual target login conflicts must be checked before native application. No activation or admin changes.
- Second pass resolves the three explicit manager fields by normalized employee code only, after all profiles. Missing/zero recorded separately; unresolved, self-links and cycles quarantined (cycles across all three relation fields detected using iterative strongly connected components). Same manager in different fields remains separate observed evidence. No inferred hierarchy, active effective date or permission. Native manager links require approved relation semantics and date rules.
- Verify counts source rows = prepared + quarantined; compare complete preview against intake and catalog. Retain raw data in original staging. Counts expected from 14.9.1 are source observations, not promised accepted totals.
- Actual native catalog/employee/account import into an isolated copy of local application DB, with admin preservation and crosswalk allocation, remains for final assembly. No new rows visible in Laravel yet.
- Stop before 14.9.5 for owner review; CI uses generated synthetic SQL only. No production release approval.
