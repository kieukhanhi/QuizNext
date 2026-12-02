# Quy trình nghiệp vụ hiện tại
## WF01 — Nhân sự
Admin -> danh sách/filter theo title/tuyến -> thêm/sửa hoặc import CSV -> group/title, mã quản lý, trạng thái -> login theo code -> session -> portal theo role. Feedback/forgot là luồng riêng; không gửi email trong khảo sát.
## WF02 — Kỳ/đề thi
Tạo kỳ (eid/status) -> danh mục -> bank (question, 4 option, answer, level, image) -> cấu trúc đề (gid, eid, danh mục/level/số câu, thời gian) -> publish. Không có workflow khóa version rõ ràng; xác minh active trùng.
## WF03 — Thi
Login -> kiểm tra status/done -> chọn đề và hạn -> lấy random -> snapshot vào quiz_result -> done=1 -> trả lời/tự lưu -> timeout/nộp -> score/percentage -> member/result. Rời trang xử lý qua JS; policy resume cần duyệt. Không đồng nhất started/completed.
## WF04 — Thi lại
Admin chọn toàn bộ/chọn người hoặc xử lý feedback -> reset cờ -> các nhánh lưu quiz_result_log và xử lý kết quả/attitude liên quan -> thi lại. Giữ dữ liệu gốc khi migration; chính sách chọn lượt điểm cần duyệt.
## WF05 — Attitude
Review record có thể sinh sau thi -> người đánh giá nhập 9 mục và nhận xét (attit 0/3 -> waiting, attit 1) -> cấp xét duyệt xác nhận (confirmed, attit 2) hoặc từ chối (rejected, attit 3) -> đánh giá lại. Có đường xác nhận trực tiếp khi attit 0. Không suy ra mọi cấp luôn bắt buộc.
## WF06 — Performance
Chọn kỳ -> nhập điểm cho employee hoặc CSV -> import tra code/eid -> insert/update -> report. Dữ liệu nguồn kinh doanh bên ngoài.
## WF07 — Report
Chọn kỳ/scope -> lấy employee, attempt, blueprint, attitude và performance -> tính theo nhánh report -> xếp loại -> UI hoặc Excel. Chi tiết dùng quy tắc khác; xem BUSINESS_RULES.
## WF08 — Passport
Admin tạo task và nhóm -> employee chọn năm/đợt/task -> nhập công việc/ngày/diễn giải -> lưu và thông báo -> manager xem/phản hồi -> tổng số hoàn thành >=4 -> báo cáo. Có nhắc lịch cron; chưa xác nhận ranh giới đợt.
## WF09 — Thông báo và trợ giúp
Admin chọn nhóm, soạn email, gửi theo số lượng -> cờ gửi/nhận; nhân viên feedback -> admin xem/xử lý; nội dung help và video theo nhóm.
## Điểm quyết định
Chốt role, kỳ active, exempt, retake, scoring, trạng thái chờ/duyệt, Passport calendar trước khi triển khai module. Không thay đổi quy tắc trong bước 01.