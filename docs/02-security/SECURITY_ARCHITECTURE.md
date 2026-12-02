# QuizNext Security Architecture — đề xuất Bước 02
## Trust boundaries
Browser không tin cậy -> HTTPS reverse proxy -> Laravel middleware (auth, CSRF, rate limit) -> FormRequest/Policy -> module use case -> transaction/DB + private storage; queue/scheduler dùng danh tính dịch vụ tối thiểu quyền; admin/employee dùng chung backend nhưng khác capability. Không tin role, uid, score, thời gian hoặc đáp án gửi từ client. Inertia session same-origin; REST integration tách token có scope nếu thực sự cần, không dùng token trong localStorage cho portal.
## Threat model / control owner
| Tài sản | Rủi ro | Kiểm soát | Bước |
|---|---|---|---|
| Tài khoản | takeover, enumeration | hash/reset/rate/MFA/session | 05/07 |
| Dữ liệu nhân viên | truy cập ngoài phạm vi | policy, scope query, exports | 07/13 |
| Đề và đáp án | lộ đáp án, sửa điểm | response allowlist, version snapshot | 09 |
| Attempt | submit trùng, race, deadline | server clock, lock, idempotency | 09 |
| Đánh giá/KPI | sửa trái quyền, thay công thức | workflow/policy/version/audit | 10/11 |
| Upload | file nguy hiểm | private/quarantine/validation | 09/12 |
| Email/job | spam, gửi nhầm, replay | scoped queue, throttle, retry/idempotency | 12 |
| Database/backup | lộ, mất dữ liệu | least privilege, backup encryption, restore | 04/14/15 |
| Build/dependency | supply chain | lockfile, review, CI, scanner | 05 |
## Authorization
Permission theo action, policy theo resource + cycle + organizational scope + assignment + state. Deny by default, áp dụng list/show/create/update/delete/export/approve/replay/job, không chỉ ẩn menu. Phạm vi: self, assigned, supervised subtree, organization (chỉ khi được cấp). Không suy ra quyền từ title hoặc request. Giới hạn scope trước filter/count/pagination/aggregation, kiểm tra cả download, API, jobs và nested records. Role grant/revoke audit, không tự cấp quyền vượt thẩm quyền. Ma trận thực tế chốt ở bước 07.
## HTTP/API
FormRequest validate loại, độ dài, enum, business constraints; allowlist writable fields, parameter binding/ORM, allowlist sort/filter. GET/HEAD chỉ đọc; POST/PATCH/DELETE cho mutation, CSRF middleware session; JSON response DTO chỉ trường cho phép, error không chứa stack/query/secret. CORS deny mặc định, allow origin cụ thể nếu cần. HTTPS, HSTS khi HTTPS ổn định, CSP triển khai report-only rồi enforce theo UI, frame-ancestors, nosniff, referrer policy, cache-control private/no-store cho dữ liệu nhạy cảm. Rate limit theo user/IP phù hợp; tránh khóa tài khoản dùng chung NAT.
## Quiz Runtime
Bắt đầu -> server xác thực participant/cycle/exam -> lưu attempt snapshot, deadline UTC -> save answer có owner/policy/state/deadline check -> transaction với version hoặc row lock -> submit/expire idempotent -> tính điểm server theo snapshot -> publish theo permission. API chỉ trả câu hỏi/lựa chọn cần hiển thị, không trả đáp án đúng trước công bố được phép. Không ghi score từ client. Unique attempt/answer/idempotency key theo design; mọi thao tác concurrent có test. Thay đổi câu hỏi/rule không sửa kết quả lịch sử; retake là attempt mới. Cấp thi lại và điều chỉnh điểm có reason, approval và audit.
## Audit log
event_id, occurred_at UTC, actor_id (hoặc service identity), action, resource_type/id, cycle_id nếu có, outcome, reason_code, correlation_id, metadata allowlist và thay đổi tối thiểu. Không log password/hash/token/answer key/nội dung nhạy cảm. IP/user agent chỉ khi cần và có retention. Ghi login/reset, quyền, import/export, attempts, retake, score/approval, publish, job. Append-only ở ứng dụng, quyền ghi tách quyền đọc, không cho UI sửa/xóa. Security audit cho deny; tránh log spam. Audit nghiệp vụ quan trọng ghi cùng transaction/outbox với mutation, rollback không ghi success giả; log denial độc lập. Truy cập/export audit có quyền riêng, audit chính việc truy cập. Đề xuất retention 12 tháng với audit bảo mật, phải duyệt trước go-live; audit kết quả theo chính sách lưu trữ nghiệp vụ. Bảo vệ log off-host khi cần, giám sát integrity, timestamp sync, backup.
## Delivery gates
Bước 05: framework middleware, env, logging, CI. 07: identity/policy. 09: quiz invariants. 10/11: workflow/scoring. 12: jobs/uploads. 13: export scopes. 14: test/restore. 15: TLS/ops. Chưa triển khai code trong bước 02.
