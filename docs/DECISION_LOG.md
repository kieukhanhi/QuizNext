# Quyết định
## Đã xác nhận
- D01: chọn phương án 3 Laravel và 15 bước; source mới ở QuizNext.
- D02: không sửa repo Quiz, không thay đổi database; chờ nghiệm thu từng bước.
## Đề xuất / cần xác nhận
| ID | Nội dung | Đề xuất để xem xét | Chốt tại |
|---|---|---|---|
| Q01 | Công thức danh sách/export 70/30 rồi 70/30 so với chi tiết 80/20 và ma trận khác | Lấy nghiệp vụ được chủ dự án xác nhận làm chuẩn, lưu cả kết quả lịch sử | 01/11 |
| Q02 | Miễn thi: trạng thái maternity và các trạng thái khác | Phân biệt miễn thi, nghỉ việc, không đủ điều kiện | 01/08 |
| Q03 | Một hay nhiều kỳ active, cách chọn đề | Ràng buộc theo kỳ và đối tượng | 01/08/09 |
| Q04 | Thi lại và ảnh hưởng đánh giá thái độ | Giữ lịch sử bất biến; xác định lượt tính điểm | 01/09 |
| Q05 | Vai trò SS/KAS/KATL, RSM/KAM/MSM/MCM, HR/SC/HO/SD/ADM/SM | Xác nhận ma trận quyền thực tế và tuyến phê duyệt; không coi menu là kiểm soát quyền | 01/07 |
| Q06 | 9 tiêu chí, 360 điểm; thang mức thái độ khác giữa dashboard và báo cáo | Chốt tiêu chí, thang điểm, ngưỡng và xử lý thiếu | 01/10/11 |
| Q07 | Passport hai đợt, giới hạn thời gian, đạt >=4 mục | Chốt lịch và quy tắc đạt/duyệt | 01/12 |
| Q08 | Mốc kết thúc thi 00:00; mất mạng/rời trang | Chốt hạn cuối và chính sách resume | 01/09 |
| Q09 | Bảng article không có model rõ, users_view thiếu trong dump | Xác minh schema triển khai thật và quyết định giữ/loại | 04 |
| Q10 | Hạ tầng, quy mô, concurrency, retention | Khảo sát trước thiết kế/kiểm thử | 03/14 |
| Q11 | Dữ liệu và secret trong legacy, repo public | Chủ repo chuyển Private và thay thông tin xác thực; không thực hiện trong bước 01 | 02/khẩn cấp |
| Q12 | KPI đa chỉ tiêu, 360, SSO, các kiểu câu hỏi mới | Để backlog sau parity, không mặc định triển khai | Sau duyệt phạm vi |

- D03 (2026-12-02): Chủ dự án nghiệm thu Bước 01, cho phép Bước 02 Security; không sửa repo Quiz, không thay đổi database. Các Q01–Q12 vẫn mở nếu chưa có quyết định riêng.

## Bước 02 — baseline thiết kế đã nghiệm thu (tham số cụ thể và vận hành vẫn cần xác nhận)
- S01: ưu tiên reset bắt buộc cho tài khoản legacy vì dữ liệu/khóa cũ có nguy cơ lộ; chỉ chuyển hash khi có đánh giá rủi ro và duyệt ngoại lệ.
- S02: auth session same-origin, CSRF, MFA bắt buộc cho quyền đặc biệt (đề xuất); chính sách cụ thể trong AUTHENTICATION_POLICY.
- S03: deny-by-default, action + resource scope; không dùng title làm authorization; ma trận nghiệp vụ chốt ở bước 07.
- S04: private storage, dữ liệu tổng hợp cho test, audit có kiểm soát truy cập và retention; giá trị retention chốt cùng chủ dữ liệu.
- S05: repo Quiz và QuizNext vẫn public tại lần kiểm tra; yêu cầu chủ repo xử lý riêng, chưa thực hiện rotation, thu hồi hoặc thay quyền riêng tư.

- D04 (2026-12-02): Chủ dự án nghiệm thu Bước 02 và cho phép Bước 03 thiết kế kiến trúc Modular Monolith trên Laravel. Không triển khai nghiệp vụ, không sửa Quiz, không thay đổi database; chưa được sang bước 04. Nghiệm thu hồ sơ không tự đóng Q01–Q12 hoặc xác nhận mọi ngưỡng chính sách; S05 vẫn tồn đọng.

## Bước 03 — baseline kiến trúc đã nghiệm thu (các tham số và nghiệp vụ mở vẫn cần xác nhận)
- A01: một Laravel modular monolith, một ứng dụng Vue/Inertia, DB mới dùng chung nhưng có owner từng nhóm bảng; không microservices, không frontend deployment riêng.
- A02: module nội bộ qua contract/use case, DTO bất biến, event sau commit; không import Eloquent model/controller của module khác; enforce dependency tests.
- A03: UI server routing Inertia, JSON same-origin cho thao tác tương tác; REST tích hợp /api/v1 chỉ khi được duyệt, không tạo HTTP giữa module.
- A04: database queue/cache/session ban đầu nếu benchmark phù hợp, Redis khi tải yêu cầu; transactional outbox cho event quan trọng, worker at-least-once và consumer idempotent.
- A05: Scoring chỉ tính điểm tổng hợp có version; Quiz sở hữu chấm kiến thức; Reporting đọc kết quả đã phát hành, không tính lại. Workflow điều phối nhưng module sở hữu chuyển trạng thái.
- A06: Laravel 13/PHP 8.5 target, PHP 8.3–8.5 được framework hỗ trợ; Vue starter kit + Inertia 3; khóa phiên bản thực tế ở 05 sau test dependencies/host. MySQL 8.4 LTS dự kiến.
- A07: Linux Nginx/PHP-FPM production, Windows local native hoặc WSL2; chưa chốt host/capacity, benchmark và SLA là đề xuất. Không tự tạo infra.
- A08: mã ID, trạng thái enum, table/index, snapshot và outbox schema chốt bước 04; không tự chọn công thức A/B, role, exemption, retake hoặc lịch Passport; Q01–Q12 giữ nguyên.

- D05 (2026-12-02): Chủ dự án nghiệm thu Bước 03, cho phép thiết kế ERD, data dictionary, constraints và mapping 17 bảng legacy ở Bước 04. Không chạy migration, không sửa repo Quiz hay database. Q01–Q12 chưa tự đóng; bước 05 chờ nghiệm thu.

## Bước 04 — baseline thiết kế đã nghiệm thu (kiểm thử thực tế còn mở)
- B01: BIGINT UNSIGNED, UTC DATETIME(6), utf8mb4, DECIMAL(18,6), case normalization verified.
- B02: 69 bảng ứng dụng dự kiến, framework tables riêng; chi tiết SCHEMA_CATALOG.json.
- B03: FK RESTRICT, composite consistency, versioning and published pointer, application cross-row invariants.
- B04: legacy attempt archived nếu thiếu exam version; giữ dữ liệu gốc, không suy ra trạng thái/điểm/công thức.
- B05: crosswalk, protected archive/quarantine, reset credentials, no implicit grants.
- B06: Q01–Q12 vẫn mở; production DDL và reconciliation chưa xác minh; không chạy migration.

- D06 (2026-12-02): nghiệm thu Bước 04, cho phép khởi tạo Laravel Core tại QuizNext; không sửa Quiz, không tác động DB production, chỉ test độc lập. Q01–Q12 vẫn mở. Bước 06 chờ nghiệm thu.

## Bước 05 — quyết định triển khai cần xác nhận
- C01: scaffold tối giản theo Laravel/Vue conventions, không cài full starter auth để tránh self-registration/schema users trái thiết kế; Identity ở 07.
- C02: Laravel 13 + Inertia 3 + Vue 3 + Vite 8 + Tailwind 4; lockfiles đã resolve từ CI và commit, hash xác minh.
- C03: SQLite local/memory, MySQL 8.4 disposable CI, migration 7 bảng framework + 3 bảng platform (audit/outbox/dedupe); 66 bảng ứng dụng còn lại theo module sau. Không kết nối production.
- C04: trang preview kỹ thuật không phải UI 06; auth và API nghiệp vụ chưa mở; không tài khoản mặc định.
- C05: CI ban đầu đạt runtime/build/audit/MySQL foundation; Pint đã sửa, lockfiles đã commit; chờ kết quả CI cuối.

- D07 (2026-12-02): CI cuối Bước 05 PASS; chủ dự án yêu cầu bắt đầu Bước 06, được hiểu là đồng ý chuyển tiếp. Merge PR #5; chỉ xây dựng UI demo, chưa xác thực hay nghiệp vụ. Bước 07 chưa được phép.

## Bước 06 — đề xuất chờ nghiệm thu
- UI01: Modern Enterprise, light theme, navy sidebar, blue primary, Vietnamese default. Brand mark Q là placeholder, chưa phải logo chính thức.
- UI02: một PortalLayout cấu hình admin/employee, AuthLayout riêng, component CSS tokens/Tailwind; không thêm dependency mới. DataGrid client-side chỉ demo, server pagination/filter/sort theo API contract khi triển khai nghiệp vụ.
- UI03: preview route chỉ local/testing; login readonly mẫu, không lưu credentials; quiz không chấm/đếm giờ thật; form dữ liệu giả lập chỉ memory; menu module tương lai có placeholder.
- UI04: WCAG 2.2 AA là mục tiêu; native dialog, keyboard, focus, labels, responsive và reduced motion. Chưa chứng nhận accessibility toàn diện.

- D08 (2026-12-02): CI Bước 06 PASS; yêu cầu triển khai tiếp bước 7 được hiểu là đồng ý chuyển tiếp; PR #6 merge. Chỉ triển khai Organization & Identity, test độc lập. Q01–Q12 còn mở; không tự ánh xạ quyền legacy.

## Bước 07 — đề xuất chờ nghiệm thu
- O01: 10 bảng catalog; thêm UNIQUE users.email nullable để reset không nhầm. Code viết hoa, login/email viết thường. 
- O02: 4 role template system_admin/HR/manager/employee; không map title; assigned deny. Manager read subtree, HR/global admin write toàn tổ chức; role editor tùy biến chưa triển khai.
- O03: active/leave login, inactive/resigned deny; không tự map legacy. Account pending/reset, admin xác minh email thủ công. Session version, rate limit, re-auth sensitive.
- O04: local/testing only, no MFA and full password blocklist yet, production blocked. CSV create-only/export with caps; Excel later; profile readonly. User confirmation required for role/status/security decisions.

- D09: CI Bước 07 PASS (46905538985, 46905554060, SHA 24ebf84); yêu cầu tiếp tục Bước 08 được hiểu là đồng ý chuyển tiếp. Merge PR #7, giữ nguyên các điểm còn mở (MFA, mail, role mapping, production guard). Áp dụng kế hoạch CI bổ sung; không tự chuyển bước 09.

## Bước 08 — đề xuất chờ nghiệm thu
- E01: 3 bảng theo catalog, explicit IDs, multiple cycles allowed at source level; no auto current cycle. Q03 chưa chốt.
- E02: UTC half-open windows, manual transitions, published roster/config frozen, completion administrative only, downstream workflow gate before production.
- E03: explicit eligibility/reason; active/leave can be eligible, inactive/resigned cannot; per-component exemption in snapshot, no score inference. Q02 chưa chốt.
- E04: HR/system_admin global manage, manager scoped/employee self read; permission migration on role templates only. Copy config only, new windows. No production, CI mandatory.

- D10 (2026-12-03): CI Bước 08 PASS on 8c5ccd3 (46910470534, 46910486251); yêu cầu Bước 09 được hiểu là đồng ý chuyển tiếp. PR #9 merged; Q02/Q03 và các production gate vẫn mở.

## Bước 09 — đề xuất chờ nghiệm thu
- QZ01: single-choice 2–6 options; one correct; score=1, percentage 6 decimals, no combined formula.
- QZ02: immutable question versions and frozen exam pool; one published exam per group/cycle or all; one initial attempt per participant/cycle; retake same version with reason and grant. Q04 remains open.
- QZ03: server deadline minimum of duration, exam and component windows; versioned autosave; idempotent submit/expiry; release score after exam closes; no answer-key delivery. Scheduler only isolated local SQLite; later workflow guards.
- QZ04: image upload and exam draft/revision/preview, group-specific question editor, Excel/full E2E/load pending; do not claim complete phase before owner reviews.

- QZ05: đề nháp có revision, preview một câu/quy tắc; công bố lại tính đủ pool; nhóm câu hỏi optional; ảnh prompt PNG/JPEG local/testing với GD, re-encode PNG/private storage/checksum; không có AV production, không ảnh lựa chọn/Excel. Khóa kỳ từ chối khi còn attempt in_progress. Full policy and downstream workflow remain reviewable.

- D11 (2026-12-03): Chủ dự án nghiệm thu Bước 09. CI 47021541822 SUCCESS trên d878b43daafe46c073dab8c0a970142f9cb8bc13 (36 tests/1692 assertions mỗi DB; 11 browser). Merge PR #10; giữ các điều kiện production và chính sách còn mở; triển khai Bước 10, chưa sang 11.

## Bước 10 — đề xuất chờ nghiệm thu
- AP01: dynamic integer levels and weights, raw sum; 9×40×1 possible, no default legacy template/rating. Q06 open.
- AP02: explicit reviewer assignment and live scope, no self-review; separate global approver; rejected revision preserved, retry while open with original template. Q05 open.
- AP03: manual/external decimal scores, draft revisions, explicit approval, previous approved retained until replacement; CSV explicit cycle + snapshot code + expected revision, atomic. Same global recorder may approve except self; final policy Phase11.
- AP04: open component and exemption enforced; no new draft outside window; decisions before cycle lock; pending rows block lock. Missing/rejected readiness and scoring Phase11. No auto KPI; local/test only. No production changes.

- D12 (2026-12-03): Bước 10 nghiệm thu, CI 47025120707 SUCCESS trên ea1efb61d532fe6a5d2d007ed799f3b2c3ae4af7 (41 tests/2231 assertions mỗi DB, 12 browser), PR #11 merged. Bước 11 được phép triển khai; không mặc định công thức legacy hay quyết định nghiệp vụ còn mở.

## Bước 11 — đề xuất chờ nghiệm thu
- SW01: A/B reference only, no seed/default. Allowlisted weighted/staged/matrix, integer basis points/thresholds, explicit rounding, raw/actual or fixed360. Q01/Q06 open.
- SW02: explicit exemption block/redistribute; missing never zero; all attempts released, choose latest/best/explicit by published rule; no policy inferred. Q02/Q04 open.
- SW03: draft version author distinct from publisher; business reference required; pin rule/flow on first result per cycle, no mixed versions. Manager scoped review and global approval steps distinct from creator/subject and each other. No production.
- SW04: reviewing only, immutable inputs/results, freshness checks, canonical pointer, correction revision, pending/missing aggregate blocks completion. List/detail/CSV same persisted result. Q05 and post-lock correction/re-pin open.

- D13 (2026-12-03): Chủ dự án nghiệm thu triển khai Bước 11, chưa xác nhận công thức chính thức; CI 47030360553 SUCCESS trên 85eeaeab05e54b9ffb2f07f4f0141214a20b075d (47 tests/2922 assertions mỗi DB, 13 browser); PR #12 merged. Cho phép Bước 12; không tự quyết định Q01/Q02/Q04/Q05/Q06/Q07.

## Bước 12 — đề xuất chờ nghiệm thu
- PN01: explicit periods/minimum/optional reminder, frozen roster per task in completion_policy; active only, no default legacy calendar or four tasks. Q07 open.
- PN02: distinct scoped reviewer, mandatory feedback if flagged or rejected, immutable submitted revision; private raster evidence, no real uploads/data in repository.
- PN03: generic inbox/deduped events, explicit templates and group announcement; local array-mail queue only, no SMTP, ambiguous delivery unknown no retry. Reminder once per user/period.
- PN04: group text help and own support feedback; video/document upload, full load/security/UAT later. No scoring policy or production changes.

- D14 (2026-12-03): Chủ dự án nghiệm thu Bước 12; CI 47035387240 SUCCESS trên 478e0cb2034c87ca172f5dbeab137b8e553bf887 (51 tests/3312 assertions mỗi DB, 14 browser); PR #13 merged. Cho phép Bước 13. Công thức chính thức vẫn chưa xác nhận.

## Bước 13 — đề xuất chờ nghiệm thu
- RA01: current approved/published source only, attempts separate, no formula/retake selection, compare numeric only same rule version.
- RA02: scoped report read and export intersect module permission; live batch queries, 5000 row cap, no projection refresh until load verification.
- RA03: XLSX native OOXML existing zip, no new unlocked dependency; Vue/CSS bars. Private snapshot, owner/current-scope recheck, 24h expiry and local cleanup. Advanced library adoption optional after review.
- RA04: migration/load/UAT and official formula remain pending. No production changes.
