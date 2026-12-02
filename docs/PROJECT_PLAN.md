# Quiz Next — Kế hoạch triển khai được duyệt
Ngày xác nhận: 2026-12-02. Chủ dự án đã chọn phương án 3 (Laravel), repo phát triển kieukhanhi/QuizNext; repo kieukhanhi/Quiz chỉ đọc để đối chiếu. Không sửa repo cũ hoặc database; từng bước cần chủ dự án nghiệm thu trước bước tiếp theo.

## Baseline
Modular Monolith; Laravel 13, PHP 8.5, Vue 3 + TypeScript + Inertia, Tailwind/shadcn-vue, MySQL 8.4 LTS, TanStack Table, ECharts, PhpSpreadsheet, Laravel Policies/RBAC, Queue/Scheduler, Pest/PHPUnit, Playwright, GitHub Actions. Phiên bản là mục tiêu, chốt tương thích ở bước 03/05. Database mới dự kiến quiznext; nguồn cũ read-only. Giao diện mới hoàn toàn. Không sao chép dữ liệu thật, SQL dump, mật khẩu, token, thông tin liên hệ cá nhân hoặc nội dung câu hỏi thực tế vào Git. Phạm vi v1: tương đương chức năng cũ đã duyệt; KPI nhiều chỉ tiêu, 360, SSO/ERP và các dạng câu hỏi bổ sung chỉ khi duyệt riêng.

## 15 giai đoạn và cổng nghiệm thu
| Bước | Phạm vi | Bàn giao / tiêu chí nghiệm thu |
|---|---|---|
| 01 Business Analysis | Inventory controller/model/view, schema, role, quy trình, công thức, vấn đề và mapping | AS-IS, inventory, rules, workflows, database, permission, issues, feature mapping; xác nhận chỗ mâu thuẫn; không sửa nghiệp vụ |
| 02 Security | Secret rotation qua chủ hệ thống, privacy, auth/password migration, data scope, API, upload, audit | Security audit/architecture/policies/checklist; không có secret hoặc dữ liệu thật trong repo |
| 03 Architecture | Module boundaries, service/domain, API, events/jobs, navigation, conventions, environments | ADR, architecture, API contract, cấu trúc source được duyệt |
| 04 Database | ERD, dictionary, PK/FK/index/unique, versioning, mapping, rollback | Mapping từng bảng/trường, JSON, hình ảnh, thi lại; không chỉnh database cũ |
| 05 Core | Laravel, Vue, Inertia, Tailwind, config, exception/logging, API, migrations/seeds, CI, tests, local setup | Cài đặt/build/test trên DB thử nghiệm; không secret |
| 06 UI | Login, admin/employee layout, grid, form, modal, filters, toast, dashboard, responsive, loading/empty/error | Design system và mockup được duyệt; chỉ giao diện mới |
| 07 Organization | Auth, profile, employees, positions, org, manager relations, states, roles, data scopes, import/export/history | Kiểm thử quyền chức năng và dữ liệu, import hợp lệ |
| 08 Evaluation | Cycle lifecycle, participants, schedules, exemptions, configuration, copy, progress, lock/history | Kỳ đánh giá độc lập, cấu hình có phiên bản |
| 09 Quiz | 9A bank/category/import/version/image; 9B exam rules/group/random/availability/retake; 9C attempts, server timer, autosave/resume/submit/grading/audit | Không vượt thời hạn, mất đáp án đã xác nhận, nộp trùng hoặc truy cập trái quyền |
| 10 Assessment | Attitude templates, criteria/scale, reviewer/remarks, performance entry/import/history, KPI extension point | Bảo toàn quy trình 9 mục/360 nếu được duyệt, nhập điểm đúng kỳ |
| 11 Scoring/Workflow | Versioned rules, weights, rounding, exemption, rating, simulator, approval and lock | Một công thức chuẩn đã duyệt cho list/detail/export; test biên và lịch sử |
| 12 Passport/Notification | Periods/tasks/eligibility/completion, evidence, feedback, approval, templates, queue/reminder/help | Tương đương hai đợt cũ theo chính sách đã duyệt, cấu hình động |
| 13 Reporting | Role dashboards, exam/attitude/performance/combined/H&S reports, filters, compare periods, Excel, query optimization | Đúng scope và kỳ; Excel khớp UI |
| 14 Migration/Testing | Read-only snapshot, ETL, ID mapping, validation, reconciliation, unit/integration/E2E/security/load/UAT/restore | Đối chiếu từng nhóm dữ liệu, exception report; không mất lịch sử; UAT |
| 15 Go-live | Server, HTTPS, SMTP, workers/scheduler, backup, final migration, smoke, manuals, rollback | Nghiệm thu tổng thể và cutover có phương án rollback |

## GitHub Actions CI — cổng kiểm thử xuyên suốt (bổ sung 2026-12-02)
Chủ dự án xác nhận bổ sung CI vào kế hoạch. Giữ nguyên 15 giai đoạn; CI là yêu cầu xuyên suốt, không phải giai đoạn thứ 16. Sử dụng workflow hiện có `.github/workflows/core-ci.yml` (QuizNext Core CI), không tạo workflow trùng lặp.
- Tự động chạy khi push vào `feature/phase-*` hoặc mở/cập nhật PR vào develop/main; có thể chạy thủ công qua Actions → QuizNext Core CI → Run workflow. Đối với commit tích hợp hoặc commit không tự kích hoạt CI, chạy thủ công khi cần xác nhận. Không bật triển khai tự động.
- Baseline bắt buộc: PHP syntax, Composer/NPM lockfiles, PHP lint (Pint), PHP static analysis (Larastan/PHPStan), Vue/TypeScript typecheck, Vite build, PHPUnit (SQLite độc lập), kiểm thử MySQL 8.4 riêng, Playwright Chromium và Composer/NPM audit. Mở rộng test nghiệp vụ theo từng bước; không coi một suite PASS là bằng chứng cho nghiệp vụ chưa có test.
- Bước 07: Auth, RBAC, data scopes, nhân viên/cơ cấu, import/export; test từ chối truy cập trái quyền và luồng UI. Bước 08: lifecycle kỳ đánh giá và phân quyền. Bước 09: ngân hàng câu hỏi, quy tắc đề, timer, autosave, submit/retake và chống nộp trùng. Bước 10–12: template, nhập điểm, công thức/rounding, workflow, passport/notification và queue. Bước 13: báo cáo, data scope và Excel. Bước 14: ETL rehearsal, reconciliation, E2E, security, tải và restore trên môi trường riêng; UAT thủ công. Bước 15: smoke trước/sau triển khai theo runbook đã duyệt; CI không tự cutover.
- Điều kiện nghiệm thu từ Bước 07: chạy CI trên đúng SHA đề nghị nghiệm thu; tất cả check bắt buộc PASS, không bỏ qua lỗi hoặc đánh dấu continue-on-error để đạt xanh; kiểm tra phạm vi test và bằng chứng UI/UAT phù hợp. Khi FAIL, ghi nhận nguyên nhân, sửa trên nhánh làm việc và chạy lại; không tự chuyển bước hoặc merge khi chưa được chủ dự án nghiệm thu. CI PASS không thay thế nghiệm thu của chủ dự án.
- Mỗi báo cáo bước ghi branch, commit SHA, liên kết workflow run, kết quả job/test, các lỗi và cách xử lý, artifact (nếu có), hạng mục chưa kiểm thử và điều kiện nghiệm thu. Xem https://github.com/kieukhanhi/QuizNext/actions.
- An toàn: runner Linux tiêu chuẩn GitHub-hosted, giới hạn thời gian job, database SQLite/MySQL tạm, dữ liệu tổng hợp, không secret production, không truy cập repo Quiz legacy hay database production; token workflow tối thiểu (contents: read). Repo hiện Public: tuyệt đối không đưa dữ liệu thật, thông tin cá nhân, mật khẩu hoặc token vào source, log hay artifact.
- Chi phí mục tiêu 0 đồng/tháng: chỉ runner tiêu chuẩn; không dùng runner trả phí, không bật dịch vụ trả phí khi chưa duyệt; theo dõi hạn mức nếu chuyển Private, ưu tiên tránh chạy trùng không cần thiết và lưu artifact có thời hạn phù hợp. Không tự đổi visibility hoặc billing của repository.
- Nâng cấp báo cáo test (JUnit/Playwright HTML, screenshot/trace khi lỗi, retention ngắn) hoặc status checks bắt buộc qua branch rules là cải tiến có thể triển khai theo nhu cầu; chỉ ghi nhận hoàn thành sau khi đã cấu hình và kiểm chứng thực tế.

## Quản trị
Main là baseline đã duyệt; develop là nhánh tích hợp; feature/phase-XX-name phục vụ từng bước; PR chỉ merge sau nghiệm thu. Repo trống cần commit khởi tạo trước. Conventional Commits; báo cáo branch, commit SHA, files, tests và blocker. Các mốc v0.1 thiết kế, v0.2 core, v0.3 UI, v0.4 org/evaluation, v0.5 quiz, v0.6 assessment, v0.7 scoring, v0.8 passport, v0.9 reporting, v1.0-rc UAT, v1.0 release. Tiến độ ở PROJECT_STATUS.md, nghiệm thu ở ACCEPTANCE_LOG.md, quyết định ở DECISION_LOG.md. Không tự sang bước mới.
## Cutover
Không chạy thử trên production; dùng dữ liệu tổng hợp hoặc snapshot được bảo vệ. Chốt cửa sổ đóng ghi hệ cũ, backup/restore đã thử, migration cuối, reconciliation và smoke test; chuyển người dùng một lần sau duyệt; rollback nếu thất bại (xử lý dữ liệu ghi mới theo runbook). Mục tiêu tải đồng thời và SLA chốt sau khảo sát.
