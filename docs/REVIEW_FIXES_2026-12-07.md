# Rà soát 07/12/2026 — khắc phục theo PR riêng

- CI bổ sung sự kiện push vào main và develop bên cạnh feature; không bỏ gate hiện hành.
- Dự kiến tách trang tuyến quản lý và quản lý chủ đề, tăng cường CSV import với category_code, loading và thông báo kết quả.
- Branch protection hiện **chưa bật**. Cần chủ repo cấu hình ở Settings → Branches/Rulesets: yêu cầu pull request, kiểm tra CI thành công, review, cấm force push/direct push cho main/develop.
- Không đụng DB production, không duyệt công thức điểm. Bước 14 PR #15 chưa nghiệm thu, không chuyển Bước 15.
