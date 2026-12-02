# Legacy Database — schema only
Nguồn: sql/danhgia_nangluc.sql ở baseline 6e6f240; dump 18.489.123 byte theo Git tree, trích xuất 17 CREATE TABLE và 16 bảng có ADD PRIMARY KEY. Có marker kết thúc dump. Không import dump, không lưu INSERT, nội dung câu hỏi, PII, hash, credential. Chưa đối chiếu schema production. Không thấy FK khai báo trong phần DDL trích xuất; liên kết sau là logic, không khẳng định FK vật lý.
| Bảng (prefix eapp_) | PK khai báo | Cột (tên schema) |
|---|---|---|
| article | chưa thấy | id,cate_id,title,alias,description,date_note,date_edit,uid,public |
| attitude_criterias | id | id,question,q_value,status |
| attitude_results | id | id,uid,code_team_leader,code_sales_sup,code_rsm,eval_id,a_value,score,rated_day,rsm_comment,ss_comment,confirm_day,status,why_rejected |
| evaluations | eid | eid,evaluation_name,status |
| help | id | id,title,note,video,add_date,gid |
| passport_feedback | id | id,uid,rid,feedback,admin_id,created |
| passport_quizz | id | id,name,description,note,gid,feedback,admin_id,status |
| passport_result | id | id,uid,pid,taskname,comment,datecomplete,time,year,created,modify,status |
| quiz_bank | id | id,question,q_value,answers,description,level,quiz_cid,ugid,question_images,qvalue_1,qvalue_2,qvalue_3,qvalue_4,status |
| quiz_category | cid | cid,category_name,status |
| quiz_exam | id | id,quizze_name,description,eid,gid,quizze_cate,quizze_time,start_day,end_day,status |
| quiz_result | id | id,question,q_value,answers,right_answer,description,level,quiz_cid,gid,uid,eid,images,starting_time,ending_time,last_response_time,score,percentage,browser,ip_address,error,error_note,status,replay |
| quiz_result_log | id | như quiz_result + add_date |
| sale_performances | id | id,code,score,eid,add_date |
| users | id | id,gid,code,password,name,starting_day,stopping_day,update_date,title,location,code_team_leader,code_sales_sup,code_rsm,passport,address,phone,email,status,note,scores,done,attit,caching,replay,send_email,mail_hs,received |
| users_feedback | id | id,fullname,code,gid,phone,email,note,add_date,status |
| users_group | gid | gid,group_name,code,level,status |
## Kiểu dữ liệu và quan hệ
- PK int(11) ở các bảng khai báo, score/percentage quiz và performance là varchar; attitude score int(5); status trộn int/tinyint/varchar; datetime và varchar date cùng tồn tại.
- users.gid -> users_group.gid; tuyến manager qua users.code (không phải FK); quiz_bank.quiz_cid -> quiz_category.cid; exam.eid -> evaluations.eid; exam.gid CSV; quizze_cate JSON.
- quiz_result/log uid -> users.id; eid -> evaluations.eid; gid -> users_group; nội dung đề/answers là JSON theo thứ tự câu; không có exam_id trong snapshot. Cần mapping theo kỳ/nhóm và xử lý không xác định.
- attitude_results.uid/eval_id -> users/evaluations; a_value, rsm_comment, ss_comment JSON/text; criteria.q_value mediumtext.
- sale_performances.code/eid -> users.code/evaluations; không thấy unique code+eid trong DDL trích xuất.
- passport_quizz.gid JSON, admin_id -> users; result.uid/pid -> users/passport_quizz; feedback.rid -> passport_result.id, uid/admin_id -> users.
- users_feedback.code/gid -> users/group; help.gid -> group; article.cate_id chưa xác định.
- users_view được Model tham chiếu nhưng không thấy CREATE TABLE/VIEW tương ứng trong dump trích xuất; xác minh runtime.
## Migration risk
Giữ legacy IDs/crosswalk, duplicate/orphan report, JSON parse, empty/zero dates, điểm chuỗi, case status, hình ảnh/file upload, lịch sử replay/log, password reset/migrate an toàn. Không tự suy ra quan hệ mơ hồ, không đổi dữ liệu cũ. DDL đầy đủ và index production cần xác nhận ở bước 04.