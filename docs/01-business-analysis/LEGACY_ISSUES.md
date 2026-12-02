# Vấn đề và giới hạn (phân tích tĩnh)
Tài liệu này chỉ ghi nhóm rủi ro, không đưa giá trị xác thực, dữ liệu người thật, hướng khai thác hoặc thông tin nhạy cảm vào repository. Repo hiện công khai; chi tiết bảo mật cần làm ở môi trường riêng tư.
| ID | Mức độ dự kiến | Nhóm vấn đề | Hướng xử lý dự kiến |
|---|---|---|---|
| I01 | Khẩn | Repo public có dump dữ liệu và cấu hình nhạy cảm | Private, rotate secrets, rà soát lịch sử, đánh giá dữ liệu lộ |
| I02 | Cao | Auth/session và quyền dữ liệu cần gia cố | RBAC/policies, hashing hiện đại, reset token |
| I03 | Cao | Input/query và request mutation chưa chuẩn | parameter binding, validation, CSRF, safe methods |
| I04 | Cao | Tính nhất quán thời hạn và trạng thái bài thi | server timer, transactional attempts, idempotency |
| I05 | Cao | Công thức report list/detail khác nhau | quyết định nghiệp vụ và test versioned rules |
| I06 | Cao | Quan hệ kỳ, nhóm và kết quả chưa đồng nhất | explicit IDs, constraints, snapshot |
| I07 | Cao | Replay có thể ảnh hưởng lịch sử thái độ | immutable history, xác nhận policy |
| I08 | Trung bình | N+1, đếm bằng array, random, LIKE | query/index/load tests |
| I09 | Trung bình | Tiêu chí 9 mục, thang 360, Passport 4 mục viết cứng | versioned configuration sau khi duyệt |
| I10 | Trung bình | Mốc ngày hết hạn 00:00, lịch đợt H&S chưa đồng nhất | xác nhận business calendar |
| I11 | Trung bình | Điểm dạng varchar, ngày dạng hỗn hợp, JSON/CSV IDs | migration validate/crosswalk |
| I12 | Trung bình | Controller lớn và nhánh copy/paste/test tồn tại | domain/service, loại bỏ code không hợp lệ sau duyệt |
| I13 | Trung bình | Thiếu thông tin users_view, article | kiểm tra DB thực tế, xác nhận retention |
| I14 | Trung bình | Không có bằng chứng test tự động nghiệp vụ trong tree đã khảo sát | characterization tests/UAT |
Không khẳng định đã khai thác hay chứng minh lỗ hổng runtime. Không thực hiện khắc phục ở bước 01. Chủ repo cần xử lý rủi ro public ngay, riêng với bước phát triển.