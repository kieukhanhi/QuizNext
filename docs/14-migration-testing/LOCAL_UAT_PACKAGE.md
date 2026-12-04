# Local migration — 14.9.9 and 14.9.10

Only for Windows Laragon local UAT, not go-live. The owner requested progression; both commits' work is submitted together for CI. No real dump, seed or result database in Git/CI.

## 1. Prepare all seven stages and report
Use Python 3.12+, Git, PHP 8.4.1+ (8.5 recommended), Composer, Node 22.12+. Restrict the private directory ACL to your Windows user, outside all repositories and web roots. No encryption provided. Keep the original SQL in C:\QuizNext-private. Create a fresh workspace; do not reuse one containing application data.

~~~cmd
cd /d C:\laragon\www\QuizNext-UAT
git pull --ff-only origin feature/phase-14-migration-testing
mkdir C:\QuizNext-private\stage-02
py -3 tools\migration\local_uat.py prepare --source "C:\QuizNext-private\danhgia_nangluc.sql" --workspace "C:\QuizNext-private\stage-02" --ack-local-uat
~~~

Checks all 17 approved aggregate counts (4419), reparses source, compares every projected row and source digest, verifies six downstream previews and accounts each source row exactly once. Quarantine counts as accounted, not native import. Compares archived score/percentage strings, preserves all source data except intentionally dropped columns at intake. No independent second mapping implementation; uses same parser/mapping. No live database access. Produces reconciliation-report.json; existing stage files verified rather than overwritten.

## 2. Make a separate clean Laravel checkout, not the existing one
~~~cmd
cd /d C:\laragon\www
git clone -b feature/phase-14-migration-testing https://github.com/kieukhanhi/QuizNext.git QuizNext-Data-UAT
cd QuizNext-Data-UAT
composer install
npm.cmd ci
npm.cmd run build
copy .env.example .env
notepad .env
~~~

Set APP_ENV=local, APP_DEBUG=false, APP_URL=http://127.0.0.1:8001, DB_CONNECTION=sqlite, DB_FOREIGN_KEYS=true, SESSION_DRIVER=file, CACHE_STORE=file, QUEUE_CONNECTION=sync, MAIL_MAILER=array. Remove DB_DATABASE and DB_URL lines; leave default SQLite path. Never use public hosting or port forwarding. Ensure new checkout path didn't exist before cloning and never overwrite a pre-existing .env/database.

~~~cmd
php artisan key:generate
if not exist database\database.sqlite type nul > database\database.sqlite
php artisan migrate --database=sqlite
php artisan quiznext:bootstrap-admin
~~~

Use a separate local admin password (15+ chars). Do not start the app yet. Copy this NEW checkout's closed admin-only SQLite (no WAL/journal files) to private seed, not the original QuizNext-UAT database.

~~~cmd
copy /-Y database\database.sqlite C:\QuizNext-private\stage-02\admin-seed.sqlite
py -3 tools\migration\local_uat.py build --source "C:\QuizNext-private\danhgia_nangluc.sql" --workspace "C:\QuizNext-private\stage-02" --ack-local-uat
~~~

Build verifies all stages again, refuses nonempty business schema, requires exact migration list and one bootstrap admin/grant, takes a read-only SQLite backup into a new private file. Publishes quiznext-uat.sqlite exclusively; native-uat-report.json and terminal summary indicate partial projection, never overwrite files. Review reports before using output. Existing admin/roles from the seed retained, never copies real old passwords, no permissions added. No Laravel migration or application database writes by importer. The new checkout is only a local test environment. Keep the private workspace for archive references. A successful build is NOT production readiness.

## 3. Test the separate checkout
Only in C:\laragon\www\QuizNext-Data-UAT, after successful build, stop any PHP processes using its DB. Confirm paths; keep its initial admin-only file as backup, don't overwrite the original checkout.

~~~cmd
cd /d C:\laragon\www\QuizNext-Data-UAT
ren database\database.sqlite database.admin-only.sqlite
copy /-Y C:\QuizNext-private\stage-02\quiznext-uat.sqlite database\database.sqlite
php artisan serve --host=127.0.0.1 --port=8001
~~~

Use http://127.0.0.1:8001/login, new admin. Check employee groups, employees, positions, accounts, evaluation cycles, archived results, passport and support; some application views filter inactive/draft/archived data. No historical snapshots, official scores, manager active links, question/exam versions or attitude scale templates activated. All source records have private archive pointers; native partial load includes group/position/employee, pending accounts, cycles/participants, question categories, exact archived score projections, safe Passport/support/help text. Questions/exams remain in quiz-preview.sqlite because difficulty/duration mapping is not approved; criteria remain in results-preview.sqlite pending labelled scale semantics. Manager links stay in employee-preview.sqlite pending relation/effective-date approval; org units not inferred. Media not restored. Blank or invalid scores and unsafe markup remain in private archive. Native sequence numbers are technical identifiers, not chronology. Native score numeric equality checked without recalculation. No notifications or emails. Actual UI UAT and policy decisions remain pending. Do not call this full native migration.

Rollback for the separate checkout: stop its server, move imported database to private storage, restore database.admin-only.sqlite to database.sqlite. Never change original QuizNext-UAT or production. Store or delete private seed/archives according to authorized retention; do not publish or sync. CI uses only synthetic SQL and synthetic admin data.
