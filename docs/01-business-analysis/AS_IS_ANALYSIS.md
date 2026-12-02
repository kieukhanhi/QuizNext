# Bước 01 — AS-IS
Ngày 2026-12-02. Baseline: kieukhanhi/Quiz@6e6f240b7c2f74e4fcead6c4693a9871277fc1c7. Phương pháp: đọc tree (1.209 mục gồm thư viện và assets), 22 controller PHP (6 frontend, 15 admin, 1 cron), 19 model, core/base controllers, cấu hình chính, template làm bài/menu/layout và DDL dump. Inventory template toàn bộ theo tên file, chưa đọc toàn bộ từng template hoặc third-party. Không chạy ứng dụng, không truy cập database thật, không gửi email, không chỉnh dữ liệu. DDL được trích xuất chỉ tên bảng/cột/kiểu/ràng buộc, không sao chép INSERT.
## Kiến trúc
PHP CodeIgniter 3.0.6 MVC; Smarty SSR, jQuery/jQuery UI, PHPExcel, MySQLi prefix eapp_, session file, SMTP/cron. ESC_Controller -> Frontend/Admin/Check/Cron controller -> nghiệp vụ; ESC_Model cung cấp get/get_by/fetch/join/save/delete. Trang mặc định dashboard; /admin quản trị; nhân viên có dashboard/member/quiz/passport, profile và password/feedback. Quyền chủ yếu theo title và mã quản lý; menu không đồng nghĩa authorization server.
## Bản đồ nghiệp vụ
1. Organization: tài khoản, chức danh, nhóm, địa bàn, quản lý trực tiếp; danh sách nhân viên/quản lý, import CSV, feedback, thi lại.
2. Evaluation: kỳ có eid, tên, trạng thái; phần lớn chọn kỳ active đầu tiên.
3. Knowledge: category -> question bank -> exam blueprint -> attempt -> answer -> scoring -> report.
4. Attitude: bộ tiêu chí JSON, cấp giám sát nhập 9 điểm/nhận xét, xác nhận hoặc trả lại; có nhánh xác nhận trực tiếp.
5. Performance: điểm kinh doanh nhập hoặc import theo code/eid.
6. Reporting: dashboard theo scope, thống kê hoàn thành, điểm và xếp hạng; danh sách, chi tiết và Excel.
7. H&S Passport: nhiệm vụ theo nhóm, năm và 2 đợt; nhân viên nhập công việc/ngày/diễn giải, phản hồi quản lý, báo cáo Excel.
8. Communication: email theo nhóm, trạng thái gửi/nhận, feedback, trợ giúp và cron.
## Phân loại phạm vi
Giữ: các chức năng nghiệp vụ có bằng chứng; lịch sử và dữ liệu. Chuẩn hóa: quyền, kỳ, state, tính điểm, nhập dữ liệu. Không sao chép: endpoint thử nghiệm, nhánh CRUD copy/paste không có model đúng, hành vi không an toàn. Chờ duyệt: các quy tắc mâu thuẫn ở DECISION_LOG. Tính năng mở rộng chưa thuộc parity.
## Tài liệu
MODULE_INVENTORY, BUSINESS_RULES, BUSINESS_WORKFLOWS, LEGACY_DATABASE, ROLE_PERMISSION_MATRIX, LEGACY_ISSUES, FEATURE_MAPPING. Cần UAT và DB production schema ở các giai đoạn sau. Hồ sơ này là baseline phân tích tĩnh, không chứng nhận đã kiểm thử toàn hệ thống.