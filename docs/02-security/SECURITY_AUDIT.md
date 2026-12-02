# Security Audit — Bước 02 (bản tóm tắt an toàn để lưu Git)
Ngày 2026-12-02. Baseline legacy: 6e6f240b7c2f74e4fcead6c4693a9871277fc1c7. Nguồn: AS-IS bước 01, metadata GitHub và đọc lại các nhóm cấu hình, auth, quiz runtime, quản trị, import/upload, mail, cron, model và DDL metadata. Không in secret, không sao chép dữ liệu, không gọi endpoint, không thử mật khẩu, không kết nối DB/SMTP. Không khẳng định exploitation hoặc runtime reachability. Mức độ là ưu tiên dự kiến, không phải CVSS đã xác minh.

## Kết quả
| ID | Mức | Nhóm rủi ro xác định | Trạng thái | Xử lý |
|---|---|---|---|---|
| S-A01 | Khẩn | Repo legacy public, có SQL dump chứa INSERT và cấu hình xác thực | Đã thấy trong Git; chưa biết đã bị truy cập hay chưa | Chủ repo containment/rotation/incident review |
| S-A02 | Cao | Cơ chế lưu và khôi phục mật khẩu legacy cần thay thế | Quan sát source | Reset bắt buộc đề xuất, hash Argon2id, reset token |
| S-A03 | Cao | Session, CSRF và cookie security cần baseline mới | Quan sát config; runtime chưa đo | Same-origin, CSRF, session rotation và secure cookies |
| S-A04 | Cao | Authorization theo title và kiểm tra phạm vi chưa đồng nhất | Quan sát cấu trúc | RBAC + resource policy, deny-by-default |
| S-A05 | Cao | Xử lý input, truy vấn và thao tác dữ liệu cần gia cố | Quan sát pattern code | Validation, binding, safe HTTP methods |
| S-A06 | Cao | Tính toàn vẹn bài thi, trạng thái và lịch sử cần bảo vệ | Quan sát source | Server-side time, transaction, audit, immutable snapshots |
| S-A07 | Cao | Upload/import/export có nguy cơ chứa nội dung không an toàn hoặc dữ liệu nhạy cảm | Quan sát chức năng | Private storage, validation/quarantine, safe exports |
| S-A08 | Cao | Cấu hình secret/email, reset và job cần quản lý tập trung | Quan sát source | Secret manager/env, queue, limit, revoke |
| S-A09 | Trung bình | Nhật ký bảo mật, theo dõi và incident response chưa có bằng chứng đầy đủ | Chưa thấy cơ chế tập trung | Structured audit, alerting, runbook |
| S-A10 | Cao | Framework/thư viện cũ, chưa có bằng chứng kiểm soát dependency | Kiểm tra phiên bản nền tảng | Pin lockfile, audit, patch, CI gates |
| S-A11 | Trung bình | Hạ tầng, backup/restore, TLS và retention chưa xác minh | Chưa truy cập máy chủ | Kiểm tra staging trước go-live |
| S-A12 | Cao | Công thức, điểm và lịch sử phê duyệt cần bảo vệ khỏi sửa trái quyền | AS-IS | Versioning, approval, restricted mutation |

## Việc chủ hệ thống cần xử lý khẩn (ngoài phạm vi thay đổi hiện tại)
1. Chuyển cả hai repo sang Private; hạn chế collaborator, kiểm tra quyền app. Không coi đổi visibility là thu hồi bản sao đã tải.
2. Kiểm kê và thu hồi/đổi secret có nguy cơ lộ (DB, SMTP, khóa ứng dụng và tài khoản liên quan); phối hợp vận hành, có kế hoạch kiểm thử dịch vụ. Không dùng lại secret legacy trong QuizNext.
3. Đánh giá phạm vi dữ liệu bị công khai, access log nếu có, clone/fork/cache và nghĩa vụ thông báo cùng chủ dữ liệu; bảo quản bằng chứng an toàn. Không khẳng định có truy cập trái phép khi chưa có chứng cứ.
4. Lập kế hoạch làm sạch lịch sử Git riêng sau containment; phối hợp người giữ bản sao; không thực hiện rewrite trong bước 02.
5. Rà soát tài khoản có nguy cơ, buộc reset mật khẩu theo quyết định của chủ hệ thống, kiểm tra nhật ký bất thường.
6. Ghi nhận kết quả riêng tư; không ghi giá trị secret hoặc danh sách nhân viên vào issue/PR công khai.
## Hạn chế
Cả hai repo vẫn Public tại lần đọc metadata. Không có quyền vận hành DB/SMTP/host trong phạm vi công việc. Không thực hiện thay đổi legacy hoặc rotation, chưa chạy SAST/DAST trên ứng dụng mới (chưa có Laravel). Chi tiết bằng chứng nhạy cảm phải lưu riêng do chủ dự án quản lý. Không coi tài liệu là đã khắc phục rủi ro.
