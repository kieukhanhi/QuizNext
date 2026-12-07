# Quy trình làm việc tập trung trên main — 07/12/2026

Theo quyết định của chủ dự án:
- main là nhánh làm việc duy nhất cho các yêu cầu tiếp theo. Không tạo nhánh feature/develop mới, không dùng develop cho quy trình thường nhật.
- Mọi chỉnh sửa được commit trực tiếp lên main với commit SHA có thể truy vết. Không force push hoặc rewrite lịch sử; giữ các nhánh cũ như lịch sử và không sử dụng tiếp.
- GitHub Actions chạy QuizNext Core CI trên từng push lên main: PHP syntax, TypeScript/Vite, PHPUnit SQLite/MySQL, migration synthetic, MySQL UAT synthetic, browser Playwright, dependency audit và static analysis.
- Nếu CI FAIL thì commit bản vá tiếp theo vào main; không coi source đó là đã đạt chất lượng phát hành cho đến khi đúng SHA PASS.
- Merge code Bước 14 không phải phê duyệt dữ liệu thật, công thức điểm, UAT hay production. Không tự chạy migration thật, triển khai, xóa dữ liệu hoặc tác động repository Quiz cũ.
- PR #17 trước đây có UI tách tuyến quản lý và chủ đề, import CSV, loading: bản Phase 14 trên main đã có giải pháp cao hơn gồm tìm kiếm, CSV preview, import transaction, spinner và tổng kết số dòng. PR #17 được hợp nhất vào lịch sử main với resolution ưu tiên source Phase 14; không copy đè bản Phase 14.

Lưu ý: commit trực tiếp lên main có rủi ro cao hơn dùng PR; nếu yêu cầu thay đổi quy trình hãy phê duyệt riêng trước. Khuyến nghị sao lưu SHA trước các thay đổi và luôn dùng CI + staging UAT.
