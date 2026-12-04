# 14.9.7 — Local historical results preview

Use only the private workspace from previous local stages. No application database, admin, legacy Quiz, production, scoring or deployment changes.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 tools\migration\local_results.py dry-run --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_results.py stage --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_results.py verify --workspace "C:\QuizNext-private\stage-01"
~~~

Creates results-preview.sqlite exclusively; dry-run writes no files. Checks all earlier previews and every projected row against intake, plus integrity and foreign keys. Uses same private NTFS workspace and hardlink requirements. The preview includes private historical answers/comments, not encrypted or anonymized. Share aggregate reports only.

## Mapping and safety

- Knowledge results and logs, attitude results and sales performance resolve through exact table+ordinal+digest evidence from 14.9.5. Every source row is prepared or quarantined, no deduplication of results even when keys or employee-cycle pairs repeat.
- Original score/percentage lexemes stored as TEXT, with full redacted source payload for linked rows; quarantine references retain ordinal/digest to intake. No arithmetic, rounding, percentage normalization, ranking, official status or formula. Invalid/missing/non-native-compatible decimal lexemes remain archived with review flags, not fabricated numeric values or eligible for native numeric import. Performance may exceed 100; no clipping.
- Preserve original question/options/answers/right_answer/level/category/group/media and times in inert payload; no link to current exam or question version assumed. Preserve source attitude answers, comments, managers, rejection reason and statuses. Blank answers + zero score flagged even if confirmed, not treated as completed. No chronology, revision, reviewer, effective date or template snapshot inferred.
- Eight observed criteria expected: preserve explicit JSON scale keys and values, no inferred labels, weights or max points. Draft candidates, not historical templates. Malformed/duplicate-key scale quarantined.
- Expected source totals from 14.9.1: 624 knowledge + 46 logs + 2060 attitude + 651 performance = 3381 result rows, and 8 criteria. Actual prepared totals require local run; no real data in CI.
- Native target tables exam_attempts/knowledge_results, assessments/assessment_answers, performance_results and assessment templates remain unmodified. This preview is not a native loader. Final assembly must handle decimal precision and explicit policy approvals; unresolved scores and snapshots remain archive evidence. Stop before 14.9.8.
