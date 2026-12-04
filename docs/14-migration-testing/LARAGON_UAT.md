# Hướng dẫn UAT trên Windows / Laragon
Chỉ dùng **clone mới riêng biệt**, database SQLite tổng hợp, loopback. Không ghi đè thư mục QuizNext cũ, không dùng .env/dữ liệu production hoặc repo Quiz. Không dùng migrate:fresh, không chạy composer update.
## 1. Kiểm tra Laragon Terminal (PowerShell)
```powershell
php -v
php -m
composer -V
node -v
npm -v
git --version
python --version
```
PHP mục tiêu 8.5 (Laravel 13 tối thiểu 8.3 theo baseline), Composer 2, Node >=22.12, Python 3. Kiểm tra pdo_sqlite, mbstring, openssl, DOM/XML, fileinfo, curl, zip, gd. Nếu PHP sai version, chọn phiên bản PHP phù hợp trong Laragon rồi mở lại terminal. Dùng where.exe php để xác định PHP CLI; không tự bỏ platform requirements.
## 2. Clone branch UAT
```powershell
cd C:\laragon\www
git clone -b feature/phase-14-migration-testing https://github.com/kieukhanhi/QuizNext.git QuizNext-UAT
cd QuizNext-UAT
git rev-parse HEAD
composer install
npm ci
if (Test-Path .env) { throw "Existing .env: stop and review" }
Copy-Item .env.example .env
php artisan key:generate
if (Test-Path database/database.sqlite) { throw "Existing DB: stop and review" }
New-Item -ItemType File database/database.sqlite
```
Nếu clone riêng tư cần quyền GitHub đã cấp. Dừng nếu bất kỳ lệnh nào lỗi. Đối chiếu SHA với CI đã PASS trước khi UAT. Kiểm tra .env và biến môi trường process: APP_ENV=local, APP_DEBUG=false, APP_URL=http://127.0.0.1:8000, DB_CONNECTION=sqlite, DB_DATABASE mặc định file database/database.sqlite của clone mới (không trỏ file khác), DB_URL trống/không có, DB_FOREIGN_KEYS=true, MAIL_MAILER=array, QUEUE_CONNECTION=sync. Không có config cache; nếu có file bootstrap/cache/config.php thì dừng và kiểm tra môi trường. Không kế thừa biến DB/MAIL từ ứng dụng khác.
```powershell
php artisan migrate --database=sqlite
php artisan quiznext:bootstrap-admin
npm run build
php artisan serve --host=127.0.0.1 --port=8000
```
Mở http://127.0.0.1:8000/login (preview tại /preview không phải portal nghiệp vụ). Bootstrap chỉ khi users trống; nhập login tự chọn chữ thường và passphrase >=15 ký tự, không có user/pass mặc định. Không expose Internet, không mở port ngoài loopback.
## 3. Tạo tài khoản theo role
Admin dùng /admin/catalogs, /admin/employees, /admin/accounts. Cấp HR organization, manager supervised có manager-link hoặc organization theo đơn vị cụ thể, employee self. Account tạo từ UI là pending/reset-only. Để kiểm tra reset tương tác, cần SMTP sink local được cấu hình không relay, ví dụ MAIL_MAILER=smtp, MAIL_HOST=127.0.0.1, MAIL_PORT là port thực tế của sink, MAIL_URL/MAIL_USERNAME/MAIL_PASSWORD không có, không dùng mail thật. Chỉ bật trong bài UAT reset, địa chỉ tổng hợp @example.invalid, kiểm tra sink hoạt động trước; lấy token từ hộp thư sink riêng và không ghi token vào evidence. Sau đó khôi phục MAIL_MAILER=array và restart artisan serve. Không dùng mailer log để lộ token. Nếu chưa có sink, U06 và các case phụ thuộc role activation bị BLOCKED; CI test recovery đã có. Không dùng tests/Browser/prepare-identity.php trên local (guard chỉ CI), không sửa DB để bypass pending.
## 4. Kiểm thử theo ma trận
[UAT matrix](UAT_MATRIX.md). Tạo dữ liệu tổng hợp mới từ UI. Giờ đánh giá nhập theo quy ước UTC của module; ghi múi giờ thực tế để kiểm tra deadline. Không tự đặt công thức chính thức; cấu hình UAT-ONLY biệt lập và không xuất sang production. Chạy tài khoản riêng, scope riêng. Lưu ảnh/log không chứa token, mật khẩu, thông tin thật.
## 5. Chạy test tự động
Dừng artisan serve bằng Ctrl+C trước browser test. Tại clone mới:
```powershell
php artisan test
npm run types:check
npm run build
python -m unittest discover -s tools/migration -p "test_*.py" -v
composer audit
npm audit --audit-level=high
npx playwright install chromium
npm run test:browser
```
PHPUnit mặc định SQLite :memory:; Python tạo file synthetic riêng. Browser local sử dụng SQLite :memory: và một số test authenticated chỉ có fixture trên CI, không suy diễn local chạy đủ 15 test. Xem CI full browser. Không chạy MySQL tests trên database Laragon đang dùng; CI dùng MySQL 8.4 disposable quiznext_ci. Test backup/reconcile dùng fixture tổng hợp, không dùng dump thật. Windows ACL cần xác minh thủ công; kiểm tra permission POSIX không thay ACL.
## 6. Bàn giao UAT
Ghi commit SHA, kết quả 42 case, ảnh lỗi, bước tái hiện và mức độ. Không commit .env, SQLite, email/token, screenshots có thông tin nhạy cảm. Chỉ gửi báo cáo đã loại dữ liệu riêng tư. Xem [phiếu](UAT_RESULT_TEMPLATE.md). Không merge PR #15, không sang Phase 15 nếu chưa có nghiệm thu riêng.
