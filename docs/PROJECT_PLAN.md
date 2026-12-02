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

## Quản trị
Main là baseline đã duyệt; develop là nhánh tích hợp; feature/phase-XX-name phục vụ từng bước; PR chỉ merge sau nghiệm thu. Repo trống cần commit khởi tạo trước. Conventional Commits; báo cáo branch, commit SHA, files, tests và blocker. Các mốc v0.1 thiết kế, v0.2 core, v0.3 UI, v0.4 org/evaluation, v0.5 quiz, v0.6 assessment, v0.7 scoring, v0.8 passport, v0.9 reporting, v1.0-rc UAT, v1.0 release. Tiến độ ở PROJECT_STATUS.md, nghiệm thu ở ACCEPTANCE_LOG.md, quyết định ở DECISION_LOG.md. Không tự sang bước mới.
## Cutover
Không chạy thử trên production; dùng dữ liệu tổng hợp hoặc snapshot được bảo vệ. Chốt cửa sổ đóng ghi hệ cũ, backup/restore đã thử, migration cuối, reconciliation và smoke test; chuyển người dùng một lần sau duyệt; rollback nếu thất bại (xử lý dữ liệu ghi mới theo runbook). Mục tiêu tải đồng thời và SLA chốt sau khảo sát.
