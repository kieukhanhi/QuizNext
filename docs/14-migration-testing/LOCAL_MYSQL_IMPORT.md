# Local MySQL 8.4 importer — Laragon only

Requires all verified private staging files. User already has a migrated quiznext_uat schema and only a bootstrap admin. Stop the PHP server, close any write clients, back up quiznext_uat first. No direct SQL dump import into Laravel, no DROP/TRUNCATE, no production, no SQLite app modifications. Restrict local private workspace ACL; no raw SQL or PII in GitHub.

~~~cmd
py -3 tools\migration\local_uat.py prepare --source "C:\QuizNext-private\danhgia_nangluc.sql" --workspace "C:\QuizNext-private\stage-02" --ack-local-uat
py -3 -m pip install -r tools\migration\requirements-mysql.txt
py -3 tools\migration\local_mysql_uat.py dry-run --source "C:\QuizNext-private\danhgia_nangluc.sql" --workspace "C:\QuizNext-private\stage-02" --user root --ack-local-uat
py -3 tools\migration\local_mysql_uat.py import --source "C:\QuizNext-private\danhgia_nangluc.sql" --workspace "C:\QuizNext-private\stage-02" --user root --ack-local-uat
~~~

Use --user quiznext_uat instead if that is the dedicated MySQL account. Password prompted separately from QuizNext admin. Database fixed to 127.0.0.1:3306/quiznext_uat, MySQL 8.4 and strict mode, FK enabled. Existing business rows reject entire load; no merge/update of existing business data. Dry run actually projects in transaction then rolls back (auto-increment sequences may advance); import repeats verification and commits only after all checks. Requires closed app and no external writers; GET_LOCK serializes importer only. Retains bootstrap admin and grant. No new active identities, no emails, notifications, manager permissions, official score rules or publication. Imported data matches existing partial local UAT projection; questions/exams/criteria/manager links remain staging until mapping approved, and all 4419 source rows must have archive pointers. Exact score values checked; any MySQL constraint failure rolls back full load. Preserve private staging for archive references. No data migration to production. CI uses separate disposable MySQL quiznext_uat service with synthetic input and test admin; real Laragon import and UI require owner UAT. 
