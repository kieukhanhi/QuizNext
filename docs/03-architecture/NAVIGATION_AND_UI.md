# Navigation & frontend architecture
One Vue/Inertia UI; Admin and Employee layouts distinct, shared UI components and auth. No Smarty or dual legacy layout. Menu based on server-generated capabilities and named routes; never substitute for server policies. Roles/scopes not finalized Q05. Vietnamese default labels proposed; localization keys and locale-aware format ready, English only if approved. UTC storage, display business timezone Asia/Ho_Chi_Minh as initial proposal, configurable. Desktop grid and mobile quiz responsive; keyboard/ARIA/focus, validation, status announced, WCAG 2.2 AA target to verify.
| Admin navigation | Child pages | Module / step |
|---|---|---|
| Tổng quan | Dashboard, tiến độ, công việc cần xử lý | Reporting 13 |
| Dữ liệu gốc & Nhân sự | Nhân viên, cơ cấu tổ chức, chức danh, nhóm, tuyến quản lý, import | Organization 07 |
| Kỳ đánh giá | Kỳ, đối tượng, cấu hình, tiến độ, khóa kỳ | Evaluation 08 |
| Ngân hàng câu hỏi | Chủ đề, câu hỏi, phiên bản, import | QuestionBank 09 |
| Tổ chức thi | Đề, cấu trúc, lịch, giám sát, kết quả, thi lại | Quiz 09 |
| Đánh giá thái độ | Bộ tiêu chí, phân công, đánh giá, phê duyệt | Assessment/Workflow 10/11 |
| Hiệu suất kinh doanh | Nhập điểm, import, lịch sử | Performance 10 |
| H&S Passport | Đợt, nhiệm vụ, kết quả, phản hồi | Passport 12 |
| Báo cáo & Phân tích | Kiến thức, thái độ, kinh doanh, tổng hợp, H&S, xuất file | Reporting 13 |
| Truyền thông & Trợ giúp | Email, thông báo, phản hồi, tài liệu | Notification/Support 12 |
| Quản trị hệ thống | Tài khoản, vai trò/quyền, công thức, workflow, audit, cấu hình | Identity/Scoring/Workflow/Shared 07/11 |
Employee: Trang chủ/nhiệm vụ -> kỳ đánh giá và bài thi -> kết quả đã công bố -> H&S Passport -> thông báo/trợ giúp -> hồ sơ/đổi mật khẩu. No manager permission inferred from frontend title; if dual role, switch authorized workspace only. Proposed routes /admin/{module}/... and /employee/{module}/...; shared login/reset. Old URLs redirect only if needed and authorized, no legacy runtime dependency. Kỳ đánh giá selector explicit for scoped pages; Passport independent.
## Shared UI contract
AppShell, AdminLayout, EmployeeLayout, AuthLayout; Sidebar/Header/Breadcrumb; DataTable with typed columns/filter/sort/pagination server-side; FormField/FormError, Dialog/Drawer/Confirm, Toast, Status, Empty/Error/Skeleton; ImportPreview/ExportJobStatus; ScopedCycleSelector; accessible charts and tabular fallback. No hardcode global font override if brand not specified; design tokens agreed 06. UI reads capability flags for visibility, server owns permission. Quiz autosave status pending/saved/error, resume only confirmed policy, server time display and version conflict resolution; no correct answer in page props.
## UI acceptance 06
Design mockups, reusable components, responsive breakpoints, localization, keyboard/focus/error states, synthetic demo data. No business CRUD before corresponding phase. No visual assets or code in step 03.
