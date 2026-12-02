# Ma trận vai trò (observed, không phải quyền chuẩn)
Nguồn: Frontend_Controller, Admin_Controller, admin/component/page_head.tpl và controller từng module. Admin base cho SD HR SC RSM KAM SS KAS KATL MCM ADM HO MSM. Frontend base chặn SD HR SC RSM KAM KATL MCM ADM HO MSM; login frontend dùng danh sách khác có SM, thiếu ADM. Cần kiểm tra login/controller/menu cùng nhau.
| Nhóm title | Menu/logic quan sát | Scope quan sát |
|---|---|---|
| HR, SC, HO | menu kỳ, ngân hàng, đề, tiêu chí, đánh giá, nhân viên, performance, email, report; Passport tùy role | thường toàn hệ thống |
| SD | admin base cho phép; không suy ra quyền từng module | cần xác nhận |
| RSM,KAM,MSM,MCM | dashboard, user/report/attitude result tùy module; có constructor chặn RSM/KAM ở vài module | thường code_rsm |
| ADM | menu nhân viên, xét duyệt tùy module, một số nơi dùng code_rsm của quản lý | scope ủy quyền cần xác nhận |
| SS,KAS,KATL | menu đánh giá cấp đầu, logic scope supervisor; Attitude_results constructor chặn nhóm này | code_sales_sup |
| SM | có trong nhánh user/admin list và login frontend, không có trong admin base allowlist | bất nhất, cần xác minh |
| Nhân viên khác | frontend member/quiz/passport/profile theo điều kiện | bản thân |
Menu header chỉ là UI, không chứng minh endpoint đã enforce quyền. Không copy các bypass. Giai đoạn 07 cần ma trận action x role x resource scope, test deny-by-default, read/write/export/approve/retake riêng; tenant/đơn vị nếu được duyệt. Các quyền CRUD cụ thể phải được chủ dự án xác nhận.