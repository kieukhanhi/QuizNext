# 14.9.8 — Local Passport, support and help preview

Private staging only, requires all verified previews from 14.9.2–7. No application DB, admin, legacy Quiz, production, scoring, notifications, email or deployment changes.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 tools\migration\local_passport.py dry-run --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_passport.py stage --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_passport.py verify --workspace "C:\QuizNext-private\stage-01"
~~~

Creates passport-support-preview.sqlite exclusively; verify checks earlier previews, source rows, integrity and foreign keys. Private NTFS ACLs and hardlink support required; not anonymized or encrypted. Share only aggregate output.

- Passport task drafts preserve exact name, description, note, status, feedback flag and explicit JSON group links. Observed admin employee IDs are not native users/roles. Invalid/unresolved group references quarantined; unknown actors flagged without inventing identities.
- Archived period candidates from explicit year/time pairs 1 or 2 only; no dates or completion policy inferred. Period-task pairs deduplicated only as links, not submission history. Preserve original task-name snapshot, comment, dates and status as source strings. No effective dates, revisions, completion or native submission state guessed.
- Feedback resolves submission and owner together; mismatched/unresolved owners/submissions quarantined. Distinct feedback records with identical text retained. Admin 0 not mapped to a fabricated author. No actor authorization inferred.
- Support archived even when sender or group unresolved; exact unique source employee code matching only, nullable references otherwise. Preserve redacted source payload; no fake profile. Contact columns already removed at intake.
- Help draft, original audience gid kept inert because role/group semantics unapproved, not mapped to employee_groups. Video references retained, never fetched or opened. Raw markup is not rendered; review/sanitize before any UI use. Article rows archive-only.
- Every source row tracked by table+ordinal+digest with prepared/archived/quarantined disposition; quarantine raw projected payload remains in local intake. Expected source counts: 7+5+6+43+10+0=71, not guaranteed prepared counts. No actual dump or personal data in CI.
- No native application import yet. 14.9.9 will reconcile all 17 tables; 14.9.10 must package and load into a separate local UAT database safely while preserving existing admin/database. Stop before 14.9.9 for acceptance.
