# Business Rules (AS-IS, chưa duyệt chuẩn TO-BE)
| ID | Quy tắc quan sát | Nguồn | Ghi chú |
|---|---|---|---|
| BR01 | login theo code/password hash; session có id/title/group/status/done | User_m::login; User | auth và account status cần chuẩn hóa |
| BR02 | group/title và code_team_leader/code_sales_sup/code_rsm quyết định phạm vi | admin/User, Dashboard, Report | quyền theo module khác nhau |
| BR03 | kỳ đánh giá status=1 được chọn làm kỳ hiện hành | Evaluations; Quizzes | không thấy invariant chỉ một active |
| BR04 | đề có eid/gid CSV, chủ đề/level/số câu JSON, thời gian phút, start/end/status | admin/Quizzes_exam | selection cần chốt |
| BR05 | active được thi khi done=0, có đề và trong thời hạn; maternity miễn; unactive/resigned không thi | Quizzes::index | trạng thái khác cần xác nhận |
| BR06 | lấy câu hỏi active theo chủ đề và độ khó; random qua model | Quizzes::index; Quizzes_bank_m | thiếu kiểm tra tổng số/trùng |
| BR07 | snapshot question/q_value/right_answer/answers, uid/gid/eid, timestamps và kết quả | Quizzes::index | dữ liệu ảnh snapshot chưa đầy đủ |
| BR08 | done=1 ngay khi tạo attempt; autosave từng đáp án; kết thúc bằng timeout | Quizzes; quizzes.tpl | không coi done là hoàn tất |
| BR09 | score=đếm câu trả lời khớp đáp án; percentage=score/(N*score_config)*percent_config; config 1/100 | Quizzes::settime/timeout; cms_config | autosave 2 chữ số, timeout round nguyên; chia 0 |
| BR10 | replay toàn bộ/chọn người/qua feedback; nhánh cá nhân lưu log, một số nhánh xóa attitude | admin/User::replay | chốt bảo toàn lịch sử |
| BR11 | tạo attitude review sau kết thúc thi nếu replay=0 | Quizzes::timeout | kiểm tra id/điều kiện ghi lặp |
| BR12 | 9 tiêu chí, tổng q_value_0..8; JSON question/asw/comment | admin/Attitude::view; Attitude_results | thang báo cáo 360, chưa xác nhận mức thực tế |
| BR13 | attit=0/3 nhập; attit=1 chờ; attit=2 xác nhận; attit=3 từ chối; có nhánh xác nhận trực tiếp | Attitude; Attitude_results | xác nhận tuyến duyệt |
| BR14 | Performance nhập thủ công/CSV; upsert import code+eid; điểm nguồn ngoài | Performances | không tự tính KPI |
| BR15 | Passport task theo gid JSON, status, feedback, admin_id | Passport_quizz | điều kiện nhóm |
| BR16 | Passport submission theo uid/pid/time/year; taskname+date bắt buộc, comment/feedback | Passport::comment | hai đợt/năm, thời gian khác nhau giữa nhánh |
| BR17 | Passport đạt >=4 mục status=1 theo đợt; export tổng và chi tiết | Passport_result; Dashboard | ngưỡng cố định |
| BR18 | nhắc Passport 16/06,16/12 | cron/Passport_mail | biểu thức tháng và giới hạn batch cần xác minh |
| BR19 | gửi email nhóm active chưa gửi; lưu send_email/received | Email; Check | không gửi trong phân tích |
## Công thức báo cáo: hai phiên bản mâu thuẫn
A — admin/Report::index (L160-235), exportExcel (L506 trở đi):
- T = round(round(số câu đúng)/(tổng số câu cấu hình đề * 1)*100). Mẫu số đang lấy blueprint, không nhất thiết số câu snapshot.
- W = round(KD*0.70 + T*0.30) nếu active, nếu không active W=KD.
- Final = round(W*0.70 + attitude/360*30).
- Ngưỡng W và Final: >=110 Game Changer; >=100 Differentiated Impact; >=95 Strong Contribution; >=85 Progressing; còn lại Need Improvement.
- Mức thái độ riêng: >=160 Luôn luôn; 80 đến dưới160 Thỉnh thoảng; dưới80 Không bao giờ.
B — admin/Report::view (L360-425) + cms_config: KD 80%, knowledge 20%; maternity chỉ lấy KD; phần còn lại dùng trọng số cấu hình. Phân loại W: >125 Exceptional, >110 đến125 Differentiated Impact, >85 đến110 Effective, >50 đến85 Becoming Effective, còn lại Need Improvement. Kết quả cuối theo ma trận W với attitude <120 hoặc >=280 ở các nhánh, không phải công thức A.
Dashboard có ngưỡng attitude 315/225/135 riêng. Không tự chốt A/B.
### Test case minh họa (không dùng dữ liệu thật)
KD=110, T=90, A=300: A W=104, Final=98 (Strong Contribution); B W=106, first Effective, final Differentiated Impact theo nhánh A>=280. Mẫu số 0, thiếu đề, thiếu điểm, exempt, boundary 85/95/100/110, nhiều lượt thi, đổi blueprint, kỳ cũ đều là regression cases cần test. 
## Yêu cầu parity
Cùng quy tắc đã duyệt phải dùng chung list/detail/export; lịch sử bảo toàn kết quả gốc và phiên bản, không tự tính lại lịch sử theo công thức mới. Các công thức trên là mô tả code, không phải quyết định nghiệp vụ.