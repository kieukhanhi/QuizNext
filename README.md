# QuizNext
Hệ thống đánh giá năng lực và hiệu suất nhân viên. Bước 14: Migration & Testing — bộ công cụ synthetic và hồ sơ UAT, chỉ local/testing. Chưa sẵn sàng production.

## Local Windows (PowerShell)
PHP 8.5 mục tiêu (Laravel 13 hỗ trợ PHP 8.3–8.5), Composer 2, Node >=22.12.0, npm, pdo_sqlite, mbstring, openssl, DOM/XML, fileinfo, curl, zip. Chỉ môi trường độc lập; không dùng .env hoặc credential production.

```powershell
git clone -b feature/phase-14-migration-testing https://github.com/kieukhanhi/QuizNext.git QuizNext-UAT
cd QuizNext-UAT
composer install
npm ci
if (Test-Path .env) { throw "Existing .env: stop and review" }
Copy-Item .env.example .env
php artisan key:generate
if (Test-Path database/database.sqlite) { throw "Existing database: stop and review" }
New-Item -ItemType File database/database.sqlite
php artisan migrate --database=sqlite
php artisan quiznext:bootstrap-admin
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```
Chỉ chạy trên clone mới và kiểm tra .env: DB_CONNECTION=sqlite, không DB_URL/DB_DATABASE trỏ hệ khác. Không ghi đè .env/file SQLite đang dùng. Không chạy migrate:fresh trên dữ liệu cần giữ. Truy cập http://127.0.0.1:8000/preview để duyệt UI; / là core preview; /up liveness; /internal/v1/core/status là JSON smoke local/testing. Không mở server ra Internet.

```powershell
php artisan quiznext:core-check
php artisan test
npm run types:check
npm run build
npx playwright install chromium
npm run test:browser
```
Dừng artisan serve trước Browser Test. PHPUnit mặc định ép SQLite :memory:, guard bổ sung; MySQL CI riêng. Không có tài khoản mặc định, không seed dữ liệu thật.
Lockfiles đã được tạo từ CI, kiểm tra checksum và lưu trong Git. Dùng composer install/npm ci. Xem [hướng dẫn](docs/05-core/LOCAL_SETUP.md), [báo cáo test](docs/05-core/TEST_REPORT.md), [kế hoạch](docs/PROJECT_PLAN.md), [tiến độ](docs/PROJECT_STATUS.md), [database](docs/04-database/DATABASE_DESIGN.md).

## Phase 06 UI
- /preview — danh mục màn hình
- /preview/login — login readonly mẫu
- /preview/admin — dashboard
- /preview/admin/employees — grid, bộ lọc, form mẫu
- /preview/employee — portal nhân viên
- /preview/employee/quiz — bài thi mẫu
- /preview/components — design system
Chỉ local/testing, không có dữ liệu thật. [Tài liệu Bước 06](docs/06-ui/DESIGN_SYSTEM.md).

## Phase 07 nghiệp vụ
Chỉ trên DB SQLite local mới, hoặc DB thử nghiệm riêng đã xác nhận. Không dùng dữ liệu thật. Bootstrap-admin chỉ chạy local/testing, khi users trống; nhập login chữ thường và passphrase >=15 ký tự, không có mật khẩu mặc định. Mở http://127.0.0.1:8000/login ; workspace tự hiển thị menu theo quyền. Tạo hồ sơ nhân viên, danh mục, tài khoản pending và grant. Recovery cần mail sandbox SMTP (không dùng mailer log hoặc mail thật); mặc định MAIL_MAILER=array không gửi email ra ngoài. Không production. [Implementation](docs/07-organization/IMPLEMENTATION.md).

## Phase 08
Sau khi kiểm tra .env SQLite local độc lập, `php artisan migrate` thêm 3 bảng và quyền evaluation cho role template hiện có. `/evaluations` sau đăng nhập, chọn Kỳ đánh giá. Dùng UTC cho lịch, tạo kỳ nháp, thêm nhân viên, rà soát điều kiện, công bố. Không có dữ liệu thật/production. [Tài liệu](docs/08-evaluation/IMPLEMENTATION.md). CI theo PROJECT_PLAN.md, không merge khi chưa PASS và nghiệm thu.

## Phase 09
Use an isolated local SQLite database only. Run php artisan migrate, npm run build; sign in with existing admin. /question-bank, /quiz/exams; employee account with self role accesses /quiz. Use synthetic data only. Create active evaluation with knowledge component and eligible participant, then publish exam. Local timeout runner: php artisan quiznext:expire-attempts or php artisan schedule:work (separate terminal, local only). No default credentials or real data. See docs/09-quiz-engine/IMPLEMENTATION.md. CI and acceptance required before 10.

## Phase 10
Only on isolated local database: php artisan migrate; npm run build; sign in to /assessment/templates, /assessment, /performance. Publish a synthetic template, assign a permitted reviewer to eligible participant of active attitude component; reviewer saves/submits and distinct HR/admin decides. Performance manual/CSV external source in active component; confirm draft. No default legacy template, no combined score. See docs/10-assessment/IMPLEMENTATION.md. CI + owner acceptance required before 11.

## Phase 11
Isolated local DB only: php artisan migrate; npm run build. /scoring/rules, /scoring/workflows, /scoring/results. No default rule or workflow. Compare synthetic A/B; draft and have a distinct authorized account publish with actual business approval reference. Use eligible participant in reviewing cycle; preview approved sources, choose explicitly, save revision, sequential review/approval then publish. Cycle cannot lock without published canonical results for eligible roster. See docs/11-scoring-workflow. No Phase 12 until CI + acceptance.

## Phase 12
Isolated local database only: php artisan migrate; npm run build. /passport/catalog, /passport, /notifications, /notifications/manage, /support. Explicit group task versions and period policy, activate, employee draft/evidence/submit, authorized reviewer confirms or rejects. Notification inbox and templates; local SQLite only CLI quiznext:passport-reminders / quiznext:notification-dispatch, queue:work and schedule:run on isolated local DB; mailer array simulation only. See docs/12-passport-notification. No Phase 13 before acceptance.

## Phase 13
Isolated local database only: php artisan migrate; npm run build. Dashboard /reports and /reports/{knowledge,attitude,performance,combined,passport,comparison}. Choose accessible cycle/period and filters, apply then export XLSX, download from export history. PHP zip extension required; expiry 24h; local SQLite cleanup php artisan quiznext:report-prune. No formula recalculation; see docs/13-reporting. No Phase 14 before acceptance.

## Phase 14 — UAT (chưa nghiệm thu)
- [Laragon UAT](docs/14-migration-testing/LARAGON_UAT.md) — clone riêng, tài khoản tự tạo, không có user/pass mặc định.
- [42 UAT scenarios](docs/14-migration-testing/UAT_MATRIX.md) — tất cả NOT_RUN, kết quả thủ công do người kiểm tra ghi.
- [Technical CI evidence](docs/14-migration-testing/TEST_REPORT.md), [UAT result template](docs/14-migration-testing/UAT_RESULT_TEMPLATE.md), [Release readiness](docs/14-migration-testing/RELEASE_READINESS.md).
- Synthetic SQLite migration only; no actual source, production DB, MySQL ETL or official scoring approval. Full browser suite runs in isolated CI; local Playwright does not create CI-only identity fixture. PR #15 draft; do not merge or proceed to Phase 15 without owner acceptance.
