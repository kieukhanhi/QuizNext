# Inventory module & màn hình
Baseline commit: 6e6f240. Các phương thức dưới đây có trong controller, không mặc định tất cả đều khả dụng hoặc hợp lệ. Đường dẫn controller tính từ application/controllers.
| Controller | Phương thức nghiệp vụ | Màn hình/đầu ra |
|---|---|---|
| Dashboard.php | index | home |
| Member.php | index | member, điểm và tỷ lệ đúng/sai |
| Quizzes.php | index,settime,timeout,settime_test | quizzes, autosave, kết thúc; test không chuyển |
| Passport.php | index,comment | passport, comment |
| User.php | login/logout/profile/changepass/forget/feedback/index/edit/import/_unique_email | login, profile, change_password, feedback; CRUD/import frontend cần xác minh |
| Check.php | index | ghi nhận received |
| admin/Dashboard.php | index | dashboard, tiến độ/top kết quả |
| admin/User.php | index/view/add/manager/feedback/viewfeed/replay/import/delete/login/forget/changepass/logout/_unique_email/checkscore | employee/manager list, CRUD, import, phản hồi, thi lại, auth; checkscore rà soát |
| admin/Evaluations.php | index/view/add/delete/publish | kỳ đánh giá list/add/edit |
| admin/Quizzes_cate.php | index/view/add/delete/publish | danh mục list/add/edit |
| admin/Quizzes_bank.php | index/view/add/delete/publish/importExcel | bank list/add/edit/import; CSV và ảnh |
| admin/Quizzes_exam.php | index/view/add/delete/publish | đề thi list/add/edit |
| admin/Attitude.php | index/view/add/delete/publish/reset/importExcel | đánh giá cấp đầu; các nhánh dư cần xác minh |
| admin/Attitude_criterias.php | index/view/add/delete/publish | tiêu chí list/add/edit |
| admin/Attitude_results.php | index/view/add/confirmed/rejected/publish | xem xét/xác nhận/từ chối |
| admin/Performances.php | index/view/import | điểm KD list/edit/import CSV |
| admin/Report.php | index/view/exportExcel | báo cáo list/detail/Excel |
| admin/Passport_quizz.php | index/view/add/delete/publish/reset/importExcel | nhiệm vụ list/add/edit; nhánh dư cần xác minh |
| admin/Passport_result.php | index/view/detail/export/subexport | theo năm, đợt, phản hồi, Excel |
| admin/Email.php | index/send | gửi email theo nhóm |
| admin/Help.php | index/add/delete | trợ giúp theo nhóm, nội dung/video |
| cron/Passport_mail.php | index | nhắc H&S theo lịch |
## Model inventory (19)
Attitude_criterias_m, Attitude_m, Attitude_results_m, Evaluations_m, Feedback_m, Help_m, Passport_feedback_m, Passport_quizz_m, Passport_result_m, Quizzes_bank_m, Quizzes_cate_m, Quizzes_exam_m, Quizzes_m, Quizzes_result_log_m, Quizzes_result_m, Sale_performances_m, User_m, User_view_m, Usergroup_m. Hai model cùng trỏ quiz_bank; hai model cùng attitude_results; users_view model cần xác minh nguồn.
## Template inventory theo nhóm
application/views/templates: home, login, member, profile, change_password, quizzes, passport, comment, layout_main, component/page_head, component/page_footer.
admin: attitude (index/add/edit), attitude_criterias (index/add/edit), attitude_results (index/add/edit), dashboard/index, email/index, evaluations (index/add/edit), help (index/add), passport_quizz (index/add/edit), passport_result (index/view/detail), performances (index/edit/import), quizzes_bank (index/add/edit/import), quizzes_cate (index/add/edit), quizzes_exam (index/add/edit), report (index/edit), user (index/add/edit/login/changepass/manager/import/feedback/viewfeed), layout_main, component/page_head/page_footer. Tất cả là .tpl. Các view PHP khác nếu có và hành vi từng nút phải được xác minh bằng runtime/UAT.
## Shared
ESC_Model, ESC_Controller, Frontend_Controller, Admin_Controller, Check_Controller, Cron_Controller, Excel, cms_helper, routes, Smarty, PHPExcel, jQuery. Không coi code vendor là nghiệp vụ.