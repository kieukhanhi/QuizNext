# Security verification checklist
Status: DESIGN = đã đề xuất thiết kế, chưa triển khai; PENDING = kiểm thử/việc vận hành chưa làm. Không có kết quả PASS runtime tại bước 02.
| ID | Test/kiểm tra | Điều kiện đạt | Bước | Status |
|---|---|---|---|---|
| T01 | Repo/secret scan | không secret/PII/dump trong tracked files; legacy rotation có xác nhận riêng | 02/05 | PENDING |
| T02 | Dependency audit | lockfiles, composer/npm audit, xử lý critical/high theo policy | 05 | PENDING |
| T03 | Login valid/invalid/disabled | session đúng, disabled bị chặn, message generic | 07 | DESIGN |
| T04 | Password storage | hash Argon2id, không plaintext, rehash policy | 07 | DESIGN |
| T05 | Legacy credential transition | reset bắt buộc hoặc ngoại lệ được duyệt, không downgrade | 07/14 | DESIGN |
| T06 | Reset | token hết hạn/đã dùng bị từ chối, revoke sessions, throttle | 07 | DESIGN |
| T07 | Session/MFA | rotate ID, logout invalidate, cookie flags, MFA admin, recovery | 07 | DESIGN |
| T08 | Brute force / enumeration | rate limit, generic response, không permanent DoS | 07 | DESIGN |
| T09 | Authorization | role/action denied mặc định; cross-scope list/show/edit/export/approve bị chặn | 07/13 | DESIGN |
| T10 | Role change | revoke/elevation, audit, không self-escalation | 07 | DESIGN |
| T11 | CSRF / HTTP methods | mutation cần CSRF, GET không ghi, invalid request bị chặn | 05/07 | DESIGN |
| T12 | Input & output | binding, allowlist sort, escaping, no stack/secrets | 05/09 | DESIGN |
| T13 | Quiz data exposure | response không chứa answer key khi chưa được phép | 09 | DESIGN |
| T14 | Attempt scope | chỉ owner/authorized scope; ID không cấp quyền | 09 | DESIGN |
| T15 | Timer | server deadline, clock client không thay đổi | 09 | DESIGN |
| T16 | Concurrent save/submit | idempotency/lock, không ghi đè sau submit | 09 | DESIGN |
| T17 | Retake/version | attempt mới, snapshot cũ bất biến | 09 | DESIGN |
| T18 | Score/workflow | server calculation, approve đúng quyền, version and audit | 10/11 | DESIGN |
| T19 | Upload/download | MIME/size/private/auth/quarantine, unsafe types rejected | 09/12 | DESIGN |
| T20 | Import/export | validation, no formula execution, scope, expiry, safe cells | 07/10/13 | DESIGN |
| T21 | Notification/job | scoped recipients, retries idempotent, no credentials, CLI scheduler | 12 | DESIGN |
| T22 | Audit | allowlist/no secret, append-only, correlation and transaction consistency | 05/07/11 | DESIGN |
| T23 | HTTP hardening | HTTPS/CSP/HSTS when ready, no debug, headers/cache/CORS | 05/15 | DESIGN |
| T24 | DB least privilege | app cannot DDL/admin; migration credentials separate | 04/15 | DESIGN |
| T25 | Backup/restore | encrypted, isolated, restore verified against RPO/RTO | 14/15 | PENDING |
| T26 | Security testing | SAST/SCA/DAST staging authorized; regression + dependency gates | 05/14 | PENDING |
| T27 | Incident response | owner/contact/rotation/retention runbook and alert tested | 15 | PENDING |
| T28 | Release gate | no unresolved critical/high risk unless explicit bounded exception; UAT and rollback | 14/15 | PENDING |
## Bước 02 acceptance
- Audit nhóm rủi ro và action owner; secret/data không được sao chép.
- Có auth/migration/data scope/API/quiz/upload/audit thiết kế và checklist traceable.
- Chủ dự án xác nhận policy đề xuất hoặc ghi open decisions; chưa coi risk đã xử lý.
- Legacy public containment thuộc chủ repo; không triển khai code/DB trong bước 02.
- Khi bắt đầu framework ở bước 05, chuyển checklist thành automated tests theo module; evidence actual pass/fail phải được ghi ở các bước tương ứng.
