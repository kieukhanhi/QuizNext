# 14.9.5 — Local evaluation preparation

Owner accepted implementation of 14.9.4; its exact commit CI passed. This is a candidate import in an isolated workspace only. No current application database, admin, production, legacy Quiz, scoring, or deployment changes. Windows UAT remains unverified. PR #15 stays unmerged.

## Windows Laragon CMD

Use the private workspace from 14.9.2–4, containing local-intake.sqlite, catalog-preview.sqlite and employee-preview.sqlite. Use restricted NTFS ACLs, outside Git and webroot. Python standard library only.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 tools\migration\local_evaluations.py dry-run --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_evaluations.py stage --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_evaluations.py verify --workspace "C:\QuizNext-private\stage-01"
~~~

Dry-run is read-only; stage publishes evaluation-preview.sqlite exclusively (NTFS hardlink support required); verify recomputes all rows against previous verified stages and checks FK/integrity. No overwrites. Output contains private identifiers; not encrypted or anonymized. Share aggregate console reports only.

## Mapping
- eapp_evaluations: source eid to preview cycle key, code LEGACY-EVAL-{eid}, trimmed name, source status retained, draft only; no inferred dates or lifecycle. Duplicate/invalid source keys or invalid names quarantined.
- One draft version per cycle, legacy_preview=true and policy_approved=false. No official formula, weights, rounding, or scoring policy.
- Participant candidates are the union of resolvable historical row pairs across eapp_quiz_result, eapp_quiz_result_log (uid/eid), eapp_attitude_results (uid/eval_id) and eapp_sale_performances (exact source employee code/eid, unique source code). Never assume all employees belong to all cycles. Employee IDs come from the verified employee preview; these are not native DB IDs.
- Deduplicate only the participant pair, not evidence rows. Each source table + ordinal, source key and projected row digest is retained in linked evidence or quarantine, including repeated records, blanks and zero scores. Original projected data remains in intake; no scoring or result data transformed here.
- Unresolved employees or cycles quarantine evidence; no fake profiles or cycles. Group snapshot NULL, eligibility unknown, scope unverified; historical group or dates not guessed from current profile. Presence of evidence does not establish eligibility, completion or approval.
- Exam rows preserve cycle reference only; exams do not establish participation. Exam conversion in 14.9.6. Result mapping in 14.9.7. Native application and admin preservation still pending final assembly.
- Compare aggregate totals against local source. Previous analysis found 4 cycles and 3,381 evidence rows across the four result tables, not a known number of distinct participants. No actual employee/cycle data in CI. All synthetic tests use generated SQL.

Stop before 14.9.6 for owner review. No online deployment or production readiness.
