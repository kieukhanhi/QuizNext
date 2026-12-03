# Tiến độ — 2026-12-02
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
| 14 Migration/Testing | ETL synthetic CI PASS (run 47050895059); native master 4/17 CI PASS (run 47053262175); quiz adapters +4 CI PASS (run 47054041803); attitude/performance adapters +3 CI PASS (run 47056246895); passport/support +6 CI PASS (run 47057517877); 17/17 synthetic source routes; 14.6 reconciliation CI #115/#116 FAIL (ownership code expectation) đã sửa; 14.7 synthetic paired backup/restore, security and performance smoke implemented, latest CI, real-source/MySQL reconciliation, app load/UAT còn chờ |
| 15 Deployment | Chưa bắt đầu |
Đã nghiệm thu triển khai 13/15; đang thực hiện Bước 14. Không tự chuyển bước. Đã chạy CI độc lập; chưa triển khai production, chưa kiểm tra dữ liệu production, chưa sửa source Quiz hay database.