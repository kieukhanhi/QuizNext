# UAT — Bước 14.8 (chờ chủ dự án kiểm tra)
Phạm vi: QuizNext local/testing, dữ liệu tổng hợp, không chạm Quiz hoặc production. Kịch bản dưới đây là kiểm thử thủ công, chưa chạy và chưa nghiệm thu. CI không thay thế UAT. Không lấy các giả định trong ví dụ làm quy tắc chính thức.
## Chuẩn bị
Làm theo [Laragon](LARAGON_UAT.md). Ghi SHA chính xác, PHP/Node, browser, phiên bản database, múi giờ UTC và giờ máy, người kiểm tra/ngày. Tạo hai nhóm và hai đơn vị thử nghiệm, hai manager có cấp dưới khác nhau, tối thiểu hai employee, một HR và một system_admin. Tạo thêm người phê duyệt độc lập khi cần. Mỗi account chỉ có grant cần kiểm tra, không dùng tài khoản admin để giả lập nhân viên. Dùng email giả @example.invalid, sandbox SMTP không chuyển tiếp để đặt mật khẩu, không dùng địa chỉ thật. Mở cửa sổ riêng cho các vai trò; không chia sẻ cookie hoặc mật khẩu.
RoleCatalog hiện có system_admin (organization toàn hệ thống), hr (organization toàn hệ thống, không identity.manage), manager (supervised hoặc organization có org_unit), employee (self). Không suy diễn mapping title legacy RSM/SS/KAM. Manager có thể review khi được gán và scope hợp lệ, không có quiz.take mặc định; nếu cần thi phải có grant employee self riêng. Không dùng grant bổ sung trong test deny-by-default.
## Kịch bản và kết quả mong đợi
Tất cả status ban đầu NOT_RUN. Ghi PASS/FAIL/BLOCKED/NOT_RUN và bằng chứng trong [phiếu nghiệm thu](UAT_RESULT_TEMPLATE.md). Trình tự phụ thuộc: thiết lập tổ chức/account -> kỳ và ngân hàng/đề -> thi/đánh giá/performance -> kết thúc kỳ -> review/publish tổng hợp -> báo cáo; Passport độc lập. Dùng hai kỳ thử nghiệm: một đang mở cho thao tác ghi, một kết thúc cho review; không chỉnh đồng hồ production hoặc SQL trực tiếp để giả lập nghiệp vụ.
| ID | Vai trò | Thao tác kiểm tra | Điều kiện đạt | Bằng chứng tự động liên quan (không thay UAT) | Status |
|---|---|---|---|---|---|
| U01 | Guest | /up, /preview, /login; mở /admin/employees khi chưa đăng nhập | health OK, preview chỉ mẫu, route bảo vệ chuyển login/chặn | CoreSmokeTest, UiPreviewTest | NOT_RUN |
| U02 | Admin | Đăng nhập bằng passphrase tự tạo, thử sai rồi logout | sai không cấp session; logout không tái sử dụng session | OrganizationIdentityTest | NOT_RUN |
| U03 | Admin | /admin/catalogs, /admin/employees tạo nhóm, đơn vị, hồ sơ, quản lý | danh mục đúng, mã trùng bị từ chối, không tạo vòng quản lý | OrganizationIdentityTest | NOT_RUN |
| U04 | Admin | Import CSV tổng hợp gồm dòng hợp lệ và sai | atomic, không ghi một phần; export đúng scope | OrganizationIdentityTest | NOT_RUN |
| U05 | Admin | /admin/accounts tạo account pending, thử đăng nhập trước reset; cấp grant đúng role/scope | pending bị chặn; không mặc định quyền; cấp quyền yêu cầu xác thực lại | OrganizationIdentityTest | NOT_RUN |
| U06 | Employee | /forgot-password và reset qua SMTP sandbox | token một lần, hết hạn bị chặn, thông báo không lộ tài khoản | OrganizationIdentityTest | NOT_RUN |
| U07 | Admin / HR | HR thử /admin/accounts, admin khóa/mở khóa employee đang có phiên | HR bị chặn; phiên cũ mất hiệu lực; mở khóa về pending | OrganizationIdentityTest | NOT_RUN |
| U08 | Manager / Employee | Xem nhân viên khác scope, dùng URL/ID trực tiếp, thử export | không lộ dữ liệu ngoài scope; employee chỉ bản thân | OrganizationIdentityTest, ReportingTest | NOT_RUN |
| U09 | Admin / HR | /evaluations tạo kỳ, phiên bản, roster, cấu hình lịch UTC, eligibility | nháp không mở thi; trùng participant bị chặn | EvaluationEngineTest | NOT_RUN |
| U10 | Admin / HR | Công bố, kích hoạt, thử thay phiên bản cũ hoặc stale edit | version công bố bất biến, xung đột bị chặn | EvaluationEngineTest | NOT_RUN |
| U11 | Manager / Employee | Xem kỳ đúng scope và thử thay đổi kỳ | đọc đúng scope; thao tác quản trị bị từ chối | EvaluationEngineTest | NOT_RUN |
| U12 | HR | /question-bank tạo câu hỏi, phương án, đáp án, sửa bản đã công bố bằng revision | phiên bản cũ giữ nguyên, input không hợp lệ bị từ chối | QuizEngineTest | NOT_RUN |
| U13 | HR | /quiz/exams tạo đề từ pool, nhóm và thời lượng, preview/publish | không publish pool thiếu; đề hợp lệ đúng nhóm | QuizEngineTest | NOT_RUN |
| U14 | Employee | /quiz bắt đầu đề được phép, chọn đáp án, refresh | snapshot ổn định, autosave đúng, không lộ đáp án đúng khi đang thi | QuizEngineTest | NOT_RUN |
| U15 | Employee | Thử truy cập attempt của nhân viên khác, nộp lại request, sửa sau submit | bị chặn ngoài scope; submit idempotent, không sửa sau finalize | QuizEngineTest | NOT_RUN |
| U16 | Employee / HR | Đề ngắn hết hạn, chạy expire-attempts local, release kết quả, cấp retake theo quyền | deadline server, attempt mới riêng, lịch sử cũ bất biến | QuizEngineTest | NOT_RUN |
| U17 | HR | /assessment/templates tạo thang điểm tổng hợp, publish revision | không tự giả định 9 tiêu chí/360, version bất biến | AssessmentPerformanceTest | NOT_RUN |
| U18 | HR / Manager | /assessment gán reviewer, lưu draft, submit | đúng scope, đủ tiêu chí mới submit, không tự đánh giá | AssessmentPerformanceTest | NOT_RUN |
| U19 | HR / Manager | reject có lý do, retry và approve bằng tài khoản khác | lịch sử giữ nguyên; reviewer không tự approve; stale bị chặn | AssessmentPerformanceTest | NOT_RUN |
| U20 | HR | /performance nhập điểm decimal, confirm, tạo revision khác | không ghi đè bản approved, chỉ approved hiện hành được dùng | AssessmentPerformanceTest | NOT_RUN |
| U21 | HR | Preview CSV performance, sửa input rồi confirm, dòng lỗi/duplicate | digest mismatch/atomic validation, không partial write | AssessmentPerformanceTest | NOT_RUN |
| U22 | Employee / Manager | Xem attitude/performance của mình hoặc cấp dưới | chỉ kết quả được phép; không thấy comment nội bộ trái quyền | AssessmentPerformanceTest | NOT_RUN |
| U23 | HR | /scoring/rules mô phỏng A/B trên số tổng hợp | không lưu công thức mặc định, không coi kết quả là chính thức | ScoringWorkflowTest | NOT_RUN |
| U24 | HR / Admin khác | Tạo rule/workflow nháp thử nghiệm, thử tự publish, dùng phê duyệt thử nghiệm ghi rõ UAT-ONLY | không tự duyệt, business reference bắt buộc; không xác nhận công thức thật | ScoringWorkflowTest | NOT_RUN |
| U25 | HR | /scoring/results với kỳ reviewing, thử thiếu điểm và chọn retake rõ ràng | thiếu không thành 0, không tự chọn điểm thi, lưu nguồn/phiên bản | ScoringWorkflowTest | NOT_RUN |
| U26 | Manager / HR / Admin | Review theo thứ tự, reject/revise, approve/publish tài khoản độc lập | đúng actor/scope, stale nguồn bị chặn, canonical pointer một kết quả | ScoringWorkflowTest | NOT_RUN |
| U27 | HR / Employee | Thử lock kỳ còn pending, sau khi đủ kết quả thử lock/archive; employee xem kết quả | lock bị chặn khi thiếu; employee chỉ bản published, lịch sử bất biến | ScoringWorkflowTest, EvaluationEngineTest | NOT_RUN |
| U28 | HR | /passport/catalog tạo task/group/period với chính sách thử nghiệm rõ ràng, activate | roster cố định, không tự mặc định 4 nhiệm vụ | PassportNotificationTest | NOT_RUN |
| U29 | Employee | /passport lưu draft, đính kèm PNG/JPEG tổng hợp, submit | đúng task/window; draft không tính hoàn thành | PassportNotificationTest | NOT_RUN |
| U30 | Employee / Manager | Tải evidence ngoài scope, upload loại sai; reviewer confirm/reject/feedback | file private, sai MIME bị từ chối, không tự confirm | PassportNotificationTest | NOT_RUN |
| U31 | HR | Đóng kỳ còn pending, xử lý pending rồi archive, xem progress | archive bị chặn khi pending; chỉ confirmed distinct được tính | PassportNotificationTest | NOT_RUN |
| U32 | HR / Employee | /notifications/manage và /notifications, nhắc việc/đọc nhiều lần trên mail array | dedupe, đúng người nhận, không gửi email ra ngoài | PassportNotificationTest | NOT_RUN |
| U33 | HR / Employee | /support bài trợ giúp draft/publish theo nhóm, gửi/giải quyết góp ý | chỉ nhóm được phép thấy bài published; resolution đúng quyền | PassportNotificationTest | NOT_RUN |
| U34 | Admin / HR / Manager / Employee | /reports dashboard, knowledge/attitude/performance/combined/passport | role/scope đúng, dùng điểm persisted, không recalculation | ReportingTest | NOT_RUN |
| U35 | HR / Manager | /reports/comparison chọn 2 kỳ và người thiếu kết quả một kỳ | giữ thiếu dữ liệu; delta chỉ cùng rule version và numeric | ReportingTest | NOT_RUN |
| U36 | Employee / Manager | Xuất XLSX có lọc, mở Excel, so số dòng/giá trị; đổi quyền rồi tải lại | khớp report, không formula execution, tải ngoài owner/scope bị chặn | ReportingTest | NOT_RUN |
| U37 | Admin | Xem /admin/audit sau thao tác grant/approve; thử lỗi validation | audit đúng actor/action, không lộ password/token/stack | OrganizationIdentityTest, CoreSmokeTest | NOT_RUN |
| U38 | Kỹ thuật | ETL synthetic 17 nguồn, chạy reconciliation, kiểm tra JSON/CSV | row balance, exact scores, archive/reject rõ ràng; release_ready=false | test_reconcile_migration.py | NOT_RUN |
| U39 | Kỹ thuật | Chạy lại ETL, test sửa điểm/owner/crosswalk trên bản sao synthetic | mismatch bị chặn, không nhân bản | test_reconcile_migration.py | NOT_RUN |
| U40 | Kỹ thuật | Backup 19 file + manifest, restore sang thư mục mới, thử checksum sai trên bản sao | phục hồi độc lập, không overwrite, dữ liệu hỏng bị từ chối | test_safety_restore.py | NOT_RUN |
| U41 | Kỹ thuật | Kiểm tra guard production bằng automated test (không bật production server) | module hiện vẫn DevelopmentOnly; không deploy bằng cách gỡ guard | các test_production_guard | NOT_RUN |
| U42 | Tất cả | Duyệt responsive desktop/mobile, menu, lỗi validation, bàn phím, tiếng Việt | thao tác dễ hiểu, ghi lại lỗi UI/UX, không lộ thông tin | Browser smoke, kiểm tra thủ công bổ sung | NOT_RUN |
## Điều kiện nghiệm thu
Kịch bản có dữ liệu tổng hợp phải ghi kết quả thực và evidence; lỗi nghiêm trọng bảo mật/mất dữ liệu/điểm sai/scope sai là blocker. Không dùng PASS mặc định hoặc lấy một test tự động làm bằng chứng cho toàn bộ dòng. Case U24 chỉ kiểm tra cơ chế trên cấu hình UAT-ONLY, không duyệt công thức thật. Nếu chưa tạo được account role hoặc chưa có SMTP sandbox, đánh dấu BLOCKED, không bypass bằng DB edit. UAT thực tế chưa thực hiện; production gates ở [release readiness](RELEASE_READINESS.md).
