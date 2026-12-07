# Tiến độ — 2026-12-07
Kế hoạch 15 giai đoạn được chủ dự án xác nhận. Baseline kế hoạch ở main; Bước 01–13 đã merge vào develop (PR #1–7, #9–14).
| Bước | Trạng thái |
|---|---|
| 01 Business Analysis | Đã nghiệm thu và merge PR #1 |
| 02 Security | Đã nghiệm thu và merge PR #2 |
| 03 Architecture | Đã nghiệm thu và merge PR #3 |
| 04 Database | Đã nghiệm thu và merge PR #4 |
| 05 Core | CI cuối PASS; đã merge PR #5 |
| 06 UI | CI PASS; đã merge PR #6 |
| 07 Organization | CI PASS; đã merge PR #7 |
| 08 Evaluation | CI PASS; đã merge PR #9 |
| 09 Quiz | CI PASS; chủ dự án nghiệm thu; merged PR #10 |
| 10 Assessment | CI PASS; chủ dự án nghiệm thu; merged PR #11 |
| 11 Scoring/Workflow | CI PASS; nghiệm thu triển khai; PR #12 merged; công thức chưa xác nhận |
| 12 Passport/Notification | CI PASS; nghiệm thu triển khai; PR #13 merged |
| 13 Reporting | CI PASS; chủ dự án nghiệm thu; PR #14 merged |
| 14 Migration/Testing | ETL synthetic CI PASS (run 47050895059); native master 4/17 CI PASS (run 47053262175); quiz adapters +4 CI PASS (run 47054041803); attitude/performance adapters +3 CI PASS (run 47056246895); passport/support +6 CI PASS (run 47057517877); 17/17 synthetic source routes; 14.6/14.7 CI PASS (run 47060353964, SHA 2f11d73); 14.8 hồ sơ UAT 42 case + Laragon + release gates, chưa UAT thủ công/nghiệm thu, CI SHA mới chờ; real-source/MySQL reconciliation, app load và production gates còn mở |
| 15 Deployment | Chưa bắt đầu |
Đã nghiệm thu triển khai 13/15; đang thực hiện Bước 14. Không tự chuyển bước. Đã chạy CI độc lập; chưa triển khai production, chưa kiểm tra dữ liệu production, chưa sửa source Quiz hay database.
## Cập nhật quy trình 07/12/2026

- Theo yêu cầu chủ dự án, PR #15 (Phase 14) đã merge source vào main ngày 07/12/2026 tại e0593f2; merge code không phải nghiệm thu UAT/cho phép production.
- Các module tuyến quản lý, chủ đề câu hỏi và CSV import nâng cao đã nằm trong main qua Phase 14; các thay đổi trùng lặp tại PR #17 được hợp nhất về lịch sử Git nhưng ưu tiên bản triển khai Phase 14 (không ghi đè chức năng mới). Bổ sung duy nhất còn thiếu: CI kích hoạt cho push trực tiếp main, tài liệu cập nhật và nhãn độ khó tiếng Việt.
- Từ nay chỉ tiếp tục phát triển trên main, không tạo nhánh mới. GitHub Actions phải chạy trên push main; sửa lỗi CI mới phát hiện trực tiếp ở main bằng commit riêng. Không tự động triển khai production hoặc thay database production.
- Các UAT 42 tình huống, migration thực tế, phê duyệt scoring và gate production vẫn OPEN; Bước 15 chỉ bắt đầu sau khi có chỉ đạo riêng.
