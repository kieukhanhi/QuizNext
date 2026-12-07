# Tổng hợp rà soát và tích hợp source — 07/12/2026

- PR #15 Phase 14 Migration & Testing: đã merge vào main (e0593f2). Không thay đổi trạng thái UAT/production.
- PR #17 Audit fixes: hợp nhất lịch sử Git, giải quyết xung đột bằng cách ưu tiên code Phase 14;  tính năng tuyến quản lý, chủ đề câu hỏi, nhập CSV theo mã chủ đề hoặc chọn toàn lô, tiến độ import và thông báo số bản ghi đã có bản đầy đủ hơn trong PR #15; giữ bản mới, không ghi đè source cũ. Các thay đổi riêng được chuyển vào main: CI push/main, tài liệu quy trình, nhãn độ khó.
- CI chạy trực tiếp main. Không tạo thêm nhánh trong dự án này.
- Phần bảo mật của repository Quiz legacy được merge độc lập vào Quiz/main; không lẫn hai codebase.
- Điểm còn mở: UAT 42 tình huống, mapping/ETL MySQL thật, công thức điểm chính thức, bảo mật production và backup/restore.

Phương án dùng main trực tiếp được chủ dự án chọn dù PR review/branch protection thường an toàn hơn.
