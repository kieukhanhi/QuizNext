# Ma trận đối chiếu Legacy -> Quiz Next
K = kế thừa; C = chuẩn hóa, không thay đổi quy tắc chưa duyệt; X = xác minh/không mặc định chuyển. Đây là mapping nghiệp vụ, chưa phải schema/implementation.
| ID | Legacy | QuizNext | Loại | Bước | Kiểm thử nghiệm thu |
|---|---|---|---|---|---|
| F01 | User login/logout/profile/changepass/forget | Identity | C | 07 | login/reset và quyền |
| F02 | User list/add/edit/delete/manager | Organization | K/C | 07 | CRUD + scope |
| F03 | User import CSV/group/title/status | Organization Import | C | 07/14 | preview, duplicate/error report |
| F04 | Dashboard employee/member score | Employee Portal | K | 06/13 | chỉ dữ liệu bản thân |
| F05 | Evaluations CRUD/publish | Evaluation | C | 08 | kỳ độc lập |
| F06 | Quizzes_cate CRUD/status | Question Bank | K | 09 | CRUD và filter |
| F07 | Quizzes_bank CRUD/image/import | Question Bank | K/C | 09 | snapshot version, CSV compatibility |
| F08 | Quizzes_exam blueprint/group/date | Exam | C | 09 | đủ số câu, đúng nhóm/kỳ |
| F09 | Quizzes index/random/autosave/timeout | Quiz Runtime | C | 09 | timer, save, submit, scoring |
| F10 | User replay/log/feedback link | Retake | C | 09 | lưu lịch sử và quyền |
| F11 | Attitude_criterias | Assessment Template | C | 10 | 9 mục cũ sau duyệt |
| F12 | Attitude, Attitude_results | Assessment + Workflow | C | 10/11 | submit, reject, confirm, direct branch nếu duyệt |
| F13 | Performances manual/CSV | Performance | K/C | 10 | upsert code/eid đúng |
| F14 | Report list/view/exportExcel | Scoring/Reporting | C | 11/13 | kết quả khớp sau chốt rule |
| F15 | Dashboard admin | Analytics | C | 13 | role, progress, counts |
| F16 | Passport_quizz | Passport Task | K/C | 12 | group and active |
| F17 | Passport comment, result/detail | Passport Submission | C | 12 | năm/đợt/feedback |
| F18 | Passport export/subexport | H&S Report | K/C | 13 | tổng/chi tiết khớp |
| F19 | Email send, Check received, cron | Notification | C | 12 | queue, recipient scope, reminders |
| F20 | User feedback/viewfeed | Support | K | 12 | gửi/xử lý |
| F21 | Help list/add/delete/video | Help | K/C | 12 | scope/upload |
| F22 | test/debug, duplicated CRUD, article/users_view | Không chuyển tự động | X | 04/09 | xác minh usage và quyết định |
| F23 | historical records and uploads | Migration | C | 14 | reconciliation, ID crosswalk |
Backlog riêng: nhiều loại câu hỏi, KPI đa chỉ tiêu, 360, SSO/ERP; chỉ triển khai khi duyệt. Không tự bỏ chức năng cũ có nghiệp vụ hợp lệ.
## Cổng nghiệm thu Bước 01
Review 8 tài liệu, xác nhận phạm vi parity và các Q01-Q12; quyết định nghiệp vụ chưa đủ căn cứ có thể ghi pending cho giai đoạn liên quan, không khóa công thức khi chưa duyệt. Chưa có runtime test, migration hay code Laravel.