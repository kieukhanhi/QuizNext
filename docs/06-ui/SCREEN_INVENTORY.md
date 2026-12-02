# UI preview inventory
All GET only, local/testing; 404 in production.
| Path | View | Demonstration |
|---|---|---|
| /preview | Preview/Index | screen catalog |
| /preview/login | Auth/LoginPreview | login visual, readonly sample password, reveal, non-authenticating action |
| /preview/admin | Admin/DashboardPreview | cycle selector, KPI cards, progress, tasks, group table |
| /preview/admin/employees | Admin/EmployeesPreview | search/group/state filters, sort, 5-row page, empty state, add/edit drawer, validation, toast; local memory |
| /preview/employee | Employee/HomePreview | sample progress/task list, portal navigation |
| /preview/employee/quiz | Employee/QuizPreview | 3 sample questions, answer selection, navigation, confirm/finish/reset; no grade/timer |
| /preview/components | Preview/Components | tokens, buttons, modal, drawer, toast, form, state panels, progress |
| /preview/{portal}/{module} | Preview/ModulePlaceholder | whitelist future menu, next phase explanation |
/ core preview from 05 retained for diagnostics (not legacy UI). /up core liveness. No API or POST added. Menu items for future modules are informative, not functional business pages.
