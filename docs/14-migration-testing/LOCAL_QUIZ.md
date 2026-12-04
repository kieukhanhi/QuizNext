# 14.9.6 — Local quiz and exam preview
Only private staging; no Laravel application DB, legacy Quiz, admin, production, publication or scoring changes. Use previous verified intake/catalog/employee/evaluation files.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
py -3 tools\migration\local_quiz.py dry-run --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_quiz.py stage --workspace "C:\QuizNext-private\stage-01"
py -3 tools\migration\local_quiz.py verify --workspace "C:\QuizNext-private\stage-01"
~~~

Creates quiz-preview.sqlite exclusively, verifies complete projected rows against prior stages, checks FK/integrity; no overwrite. Private NTFS ACLs and hardlink support required; no encryption/anonymization. Share aggregate output only.

Categories inactive, questions/exams draft; legacy IDs crosswalk, not native IDs. Preserve exact prompt, explanation, source status, option labels and keys 1–4 and explicit answer key. Numeric legacy levels retained without easy/medium/hard mapping. Missing group scope is not assumed universal. Media paths retained as inert metadata only, no access/fetch; markup not rendered, needs review. Invalid/duplicate keys, malformed options, unresolvable answers/references and malformed exam rules quarantined. Raw source rows remain in intake, every source row tracked by table+ordinal+digest. Duplicate JSON keys rejected; numeric option labels not coerced to text. Exam group CSV and JSON rules (chude,level,question) resolve explicit references; retain exact original config, raw duration and time values. No unit conversion, timezone inference, availability, eligibility or rule changes. Duplicate rules rejected, no silent merging. Prepared counts mean structural preview only, not publishable questions or validated exam capacity. All native application, media manifest, difficulty mapping, duration/time policy and rule publication decisions remain pending. Synthetic tests only in CI. Stop before 14.9.7.
