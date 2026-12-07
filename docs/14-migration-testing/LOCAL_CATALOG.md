# 14.9.3 — Local catalog preparation (not operational import)
This step follows 14.9.2. No application DB writes, admin changes, or network access. The owner has requested continuation; actual Windows UAT remains unverified. PR #15 stays unmerged.

Use the verified stage workspace from LOCAL_SQL_INTAKE.md, outside repository and webroot, with restricted Windows ACLs. Python standard library only.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 tools\migration\local_catalog.py dry-run --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_catalog.py stage --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_catalog.py verify --workspace "C:\QuizNext-private\stage-01"
~~~

Dry-run is read-only, stage exclusively publishes catalog-preview.sqlite in the same private workspace, verify recomputes and compares every staged row against the verified intake. Existing files are never replaced. Requires NTFS hardlink support on Windows. No source row or individual value printed to console; private files are not anonymized or encrypted.

## Mapping decisions (provisional, owner review)
- employee_groups: source gid to group candidate, trim/uppercase code, trim name, integer level if valid, inactive pending review; preserve source status. Invalid or colliding keys/codes quarantined, not silently merged. The legacy gid is a crosswalk key, not an assigned app ID.
- positions: exact trimmed nonblank title; deterministic LEGACY-POS- SHA256 code; inactive; preserve case variants, no inferred full title, role or permission. Blank/invalid titles counted and not filled.
- org_units: NOT generated from location. Preserve exact trimmed location observations separately with counts; no hierarchy or assignment guessed. Owner approval of an organization map is still required. Future employee import may preserve location in employees.location with org_unit_id NULL if approved.
- Group coverage is counted per source employee row, not an employee import. No employee, user or manager link created. Native catalog application and ID crosswalk allocation into a separate UAT target must follow before employee load.
- No scoring changes. No upload of dump, staging or real data to GitHub; tests use synthetic fixtures only.

## Acceptance
Check counts and unresolved group references on local data. Confirm provisional title and group mapping and explicitly decide how to handle organization units. Stop before 14.9.4; do not write to the current SQLite database until an isolated target and admin-preservation procedure is reviewed.
