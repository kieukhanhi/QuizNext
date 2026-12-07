# QuizNext — mở giao diện trên Vibe Host (production opt-in)

## Quan trọng
Code có thể bật giao diện production theo lựa chọn chủ dự án nhưng không đồng nghĩa UAT 42 case, công thức điểm, migration thật, MariaDB 11 và backup đã nghiệm thu. Tránh dùng dữ liệu nhân viên thật trước khi hoàn tất các gate vận hành. Không đổi APP_ENV=local để vượt chặn, không bật APP_DEBUG.

## Phạm vi kỹ thuật
- `QUIZNEXT_PRODUCTION_UI_ENABLED=true` mở trang `/` chuyển đến `/login`, cùng toàn bộ route nghiệp vụ có sẵn dưới middleware xác thực/phân quyền.
- Các trang `/preview` và API nội bộ test vẫn 404 khi APP_ENV=production.
- Gate production kiểm tra HTTPS từ APP_URL, APP_DEBUG=false, APP_KEY base64/32-byte, SESSION_SECURE_COOKIE=true, SESSION_ENCRYPT=true, SESSION_HTTP_ONLY=true, SESSION_DRIVER=database, MariaDB và database name được allowlist.
- Không có đăng ký công khai, không có mật khẩu mặc định. Các thao tác nghiệp vụ vẫn dùng quyền và audit hiện hành.

## Cấu hình bắt buộc trên Vibe Host
Chọn đúng ứng dụng QuizNext, gắn database riêng u3_quiznext_db; Vibe Host có thể thêm DB_NAME/DB_USER, nhưng Laravel cần DB_DATABASE/DB_USERNAME. Các giá trị là ví dụ, không đưa mật khẩu hoặc APP_KEY lên GitHub:
```dotenv
APP_NAME=QuizNext
APP_ENV=production
APP_DEBUG=false
APP_URL=https://quiznext.sitehosting.io.vn
APP_KEY=base64:<SECRET_KEY_GENERATED_ONCE>
DB_CONNECTION=mariadb
DB_HOST=<INTERNAL_HOST_FROM_VIBE_HOST>
DB_PORT=3306
DB_DATABASE=u3_quiznext_db
DB_USERNAME=u3_quiznext_db
DB_PASSWORD=<SECRET_DB_PASSWORD>
DB_COLLATION=utf8mb4_unicode_ci
SESSION_DRIVER=database
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_HTTP_ONLY=true
SESSION_SAME_SITE=lax
CACHE_STORE=file
QUEUE_CONNECTION=sync
QUIZNEXT_PRODUCTION_DATABASE=u3_quiznext_db
QUIZNEXT_PRODUCTION_UI_ENABLED=true
QUIZNEXT_ALLOW_PRODUCTION_BOOTSTRAP=false
```

## Trình tự bắt buộc trước khi đăng nhập
1. Xác nhận CI PHP 8.4, đặc biệt job migration MariaDB 11.4 trên dữ liệu tổng hợp, và build chính xác SHA mới nhất. Kiểm tra phiên bản server MariaDB Vibe Host thực tế và khác biệt phiên bản; MySQL tests không chứng minh MariaDB PASS.
2. Sao lưu database và cấu hình; xác minh u3_quiznext_db đúng là database trống thuộc QuizNext; không dùng shop1 hay database của Quiz cũ.
3. Nếu đã nghiệm thu các điều kiện triển khai, trong terminal Vibe Host vào thư mục ứng dụng và chạy: `php artisan migrate:status --database=mariadb` trước, rồi `php artisan migrate --database=mariadb --force` đúng một lần. Không dùng migrate:fresh hoặc reset, không tự chạy migrations lúc build.
4. Bật tạm biến `QUIZNEXT_ALLOW_PRODUCTION_BOOTSTRAP=true`, Redeploy để áp dụng, chạy thủ công trong terminal `php artisan quiznext:bootstrap-production-admin` và tự nhập login/password riêng. Lệnh từ chối DB khác, từ chối khi đã có người dùng. Tuyệt đối không đưa mật khẩu vào logs hoặc CLI arguments.
5. Xóa/tắt `QUIZNEXT_ALLOW_PRODUCTION_BOOTSTRAP` ngay, lưu biến và Redeploy. Không tự khởi tạo tài khoản mặc định qua GitHub hoặc website.
6. Truy cập https://quiznext.sitehosting.io.vn/login qua HTTPS. Kiểm tra login, logout, /workspace, phân quyền admin/employee, CSRF và phiên làm việc. Kiểm tra cookie Secure/HttpOnly; chỉ sau đó nhập dữ liệu thử nghiệm.

## Giới hạn
- Laravel 13 dùng driver MariaDB, nhưng đặc biệt bản MariaDB trước 11.8.1 có khác biệt với các truy vấn update/delete kèm limit. Cần UAT trên đúng phiên bản server của Vibe Host.
- Lệnh bootstrap và migration cần Terminal/SSH của Vibe Host; nếu không có quyền terminal, cần hỗ trợ từ nhà cung cấp. Không tạo endpoint HTTP cài đặt tài khoản để thay thế.
- CI MariaDB 11.4 chỉ kiểm tra schema + constraints trên runner tạm; không phải kiểm thử website production.
- Chưa mở scheduler, gửi email thật, ETL dữ liệu cũ hoặc công thức điểm chính thức.

## Trang trắng do Chrome chặn JS/CSS (mixed content)
- Nếu `/login` trả 200 nhưng DevTools → Network báo `(blocked:mixed-content)` với `/build/assets/*.css` hoặc `*.js`, ứng dụng đang sinh liên kết HTTP trên trang HTTPS.
- Vibe Host Environment Variables: `APP_URL=https://quiznext.sitehosting.io.vn` và `ASSET_URL=https://quiznext.sitehosting.io.vn` (đúng nguyên URL, không đặt thêm dấu ngoặc kép).
- AppServiceProvider chỉ gọi `URL::forceScheme('https')` trong production khi APP_URL có scheme HTTPS. Không kích hoạt trong môi trường local/testing; không dùng TRUSTED_PROXIES='*' khi chưa xác định phạm vi proxy.
- Redeploy để áp dụng config rồi tải lại bằng Ctrl+Shift+R; trong DevTools kiểm tra CSS/JS không bị blocked:mixed-content và trả HTTP 200.
- GitHub Actions MariaDB production smoke chạy HTTP ở nội bộ, sau đó xác nhận HTML vẫn tạo URL asset HTTPS và không sinh HTTP assets.
