# QuizNext
Hệ thống đánh giá năng lực và hiệu suất nhân viên. Bước 06: Design System & UI/UX — giao diện preview dữ liệu giả lập; chưa có xác thực hoặc nghiệp vụ thật.

## Local Windows (PowerShell)
PHP 8.5 mục tiêu (Laravel 13 hỗ trợ PHP 8.3–8.5), Composer 2, Node >=22.12.0, npm, pdo_sqlite, mbstring, openssl, DOM/XML, fileinfo, curl, zip. Chỉ môi trường độc lập; không dùng .env hoặc credential production.

```powershell
git clone -b feature/phase-06-ui https://github.com/kieukhanhi/QuizNext.git
cd QuizNext
composer install
npm ci
Copy-Item .env.example .env
php artisan key:generate
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite }
php artisan migrate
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
