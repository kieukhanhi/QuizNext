# QuizNext — PHP 8.4 / Nixpacks / Vibe Host

## Phạm vi
Đã chuẩn hóa phiên bản tối thiểu `php: ^8.4.1` trong composer.json, đồng bộ metadata của composer.lock mà không cập nhật các bản package đã khóa và đổi Core CI sang PHP 8.4. Nixpacks PHP provider nhận diện phiên bản qua composer.json và chọn PHP 8.4.

## Cấu hình Vibe Host khuyến nghị
- **Từ repo Git:** `https://github.com/kieukhanhi/QuizNext` — nhánh `main`, thư mục gốc trống.
- **Framework preset:** PHP / Laravel nếu có; nếu không, để tự nhận diện Nixpacks từ `composer.json`.
- **Lệnh cài đặt:** nên để tự nhận diện (Composer và npm). Không dùng `--ignore-platform-reqs` để che lỗi PHP hoặc extensions. Nếu Vibe Host cho nhập thủ công, đảm bảo chạy `composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader` và `npm ci` trong build.
- **Lệnh build:** `npm run build`, sau khi đã cài Composer và Node dependencies.
- **Node:** 22.12 trở lên hoặc bản 24.x do Vibe Host hỗ trợ; Node 22.11 không đáp ứng `package.json`.
- **Thư mục kết quả build:** để trống, vì Laravel là ứng dụng chạy server; không đặt `dist`.
- **Lệnh chạy:** dùng Nixpacks PHP nginx/PHP-FPM mặc định, không dùng `npm start` hoặc `php artisan serve` cho production.
- **Cổng:** phải khớp cổng webserver của môi trường Vibe Host; Nixpacks PHP mặc định dùng nginx, thường cổng 80 (không tự nhận cổng 8000 nếu chưa cấu hình).
- **Biến môi trường cần cung cấp qua Vibe Host:** `NIXPACKS_PHP_ROOT_DIR=/app/public`; APP_KEY, APP_URL, APP_ENV, DB_*, SESSION_SECURE_COOKIE, mail và credentials tùy môi trường. Không commit secrets.

## Giới hạn phát hành
Source hiện vẫn có guard `DevelopmentOnly`: các route nghiệp vụ và đăng nhập chỉ hoạt động trong local/testing. Không đổi APP_ENV=local trên Internet để vượt guard. Không mặc nhiên coi build thành công là sẵn sàng production. 42 case UAT, công thức điểm, migration dữ liệu thật, auth và kiểm thử security/backup/restore vẫn cần duyệt riêng ở Bước 15.

## Kiểm tra khi Vibe Host build lại
1. Nixpacks PHP plan cho thấy `php84` (PHP 8.4.1+).
2. Composer hoàn tất mà không bỏ qua kiểm tra platform; thấy `package:discover` hoàn tất.
3. npm install và Vite build hoàn tất; thư mục server root trỏ tới `/app/public`.
4. Nếu vẫn lỗi, lấy 30–50 dòng lỗi trước dòng `exit code: 1` (đặc biệt lỗi package, extension, artisan) để xác định nguyên nhân.

Không truy cập production DB, không chạy migrate trên host thật trong thay đổi này.

## Lỗi Nginx duplicate location / — xử lý từ source
- Source có `nginx.template.conf` tại root; Nixpacks PHP provider sẽ sử dụng template repo thay vì template mặc định. File khai báo duy nhất một `location /` dùng Laravel front controller, `root /app/public` và `listen ${PORT}` do Vibe Host cung cấp.
- Không cần khai báo `IS_LARAVEL` hay `NIXPACKS_PHP_FALLBACK_PATH`; nếu chúng được hệ thống tự thêm ở runtime, template riêng vẫn không tạo khối `location /` thứ hai.
- **Giữ Nixpacks PHP build** và bỏ giá trị Start Command tùy chỉnh để Nixpacks chọn script PHP-FPM/nginx mặc định. Lưu lại cấu hình trước khi chỉnh; Vibe Host có thể thêm giới hạn riêng.
- Chọn **Rebuild/Redeploy** từ SHA mới nhất của main, không chỉ Restart container cũ. Kiểm tra nhật ký Nginx `duplicate location` biến mất. Nếu lỗi tiếp tục, xác minh build plan thực tế có dùng `/app/nginx.template.conf` hay không.
- Đây chỉ sửa cấu hình webserver. Route nghiệp vụ production vẫn chặn bởi `DevelopmentOnly`; không chạy migration database trên host thật hoặc đặt APP_ENV=local trên host công khai.
