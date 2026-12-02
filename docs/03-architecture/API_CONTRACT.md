# API & UI Contract — draft v0.1
No endpoints implemented. Internal module calls are PHP contracts, not REST. Inertia web routes return page props and standard redirects/validation errors; same-origin JSON endpoints under /internal/v1 use web session middleware + CSRF (not stateless default api group). External integrations /api/v1 disabled until separately approved, then scoped token auth, versioning and audit. Do not force Inertia page response into JSON envelope.
## Resource design
Server-derived actor, scope and status; IDs opaque to UI (storage type in 04); cycle in route where required, all nested IDs validated. UTC ISO 8601 timestamps, UI localized; decimal score serialization as string with documented rounding. Pagination page (>=1), per_page default 25 max 100, sort/filter allowlist; stable tiebreaker id. List counts are scoped. IDs do not grant authority.
## JSON success & error shape (examples synthetic)
```json
{"data":{"id":"example-attempt","state":"in_progress","version":3,"deadline_at":"2026-12-02T09:00:00Z","server_now":"2026-12-02T08:30:00Z"},"meta":{"request_id":"example-request"}}
```
```json
{"data":[],"meta":{"page":1,"per_page":25,"total":0,"last_page":1,"request_id":"example-request"}}
```
```json
{"error":{"code":"VALIDATION_FAILED","message":"Dữ liệu chưa hợp lệ","fields":{"example_field":["Giá trị không hợp lệ"]}},"meta":{"request_id":"example-request"}}
```
Fields excluded by allowlist; no debug/secret. 200 read/update; 201 create; 202 accepted async job with status URL; 204 no body if selected; 401 unauthenticated JSON (web redirect separate), 403 forbidden, 404 missing or scope-hiding consistently, 409 conflict/version/deadline/state, 419 Laravel CSRF session expired normalized, 422 validation, 429 throttled Retry-After, 500 generic request id. Error codes stable: AUTH_REQUIRED, FORBIDDEN, NOT_FOUND, VALIDATION_FAILED, VERSION_CONFLICT, ATTEMPT_CLOSED, CYCLE_LOCKED, IDEMPOTENCY_CONFLICT, RATE_LIMITED, SERVER_ERROR. Client recovery for expired session preserves only acknowledged saves; no client clock trust.
## Representative same-origin JSON contracts
| Method / path (prefix /internal/v1) | Input / output | Policy + stage |
|---|---|---|
| GET /employees | scope/filter/page -> summaries | employee read 07 |
| POST /employees/imports | private file ref -> job/status | import 07 |
| GET /cycles/{cycle}/participants | scoped participants | cycle view 08 |
| POST /cycles/{cycle}/exams/{exam}/attempts | idempotency key -> attempt/deadline | participant eligibility 09 |
| GET /attempts/{attempt} | questions/options, acknowledged responses, server time/state/version; no answer key | owner/view 09 |
| PUT /attempts/{attempt}/answers/{question} | selected option(s) supported by approved question type, expected_version | owner, deadline/state 09 |
| POST /attempts/{attempt}/submit | expected_version + idempotency key -> final state/receipt | owner 09 |
| POST /attempts/{attempt}/retakes | reason -> grant/new attempt per policy | retake 09 |
| POST /cycles/{cycle}/assessments/{assessment}/submit | answers/remarks, expected_version | assigned reviewer 10 |
| POST /assessments/{assessment}/decisions | decision/reason/version | workflow 11 |
| POST /cycles/{cycle}/performance-imports | private file ref -> job/status | import scope 10 |
| POST /cycles/{cycle}/scoring/simulations | approved rule version + sample inputs | scoring manage 11 |
| POST /cycles/{cycle}/results/{result}/publish | version, reason | publish 11 |
| GET /passport/periods/{period}/tasks | eligible scoped tasks | passport 12 |
| POST /passport/periods/{period}/submissions | task, approved data, file refs | owner 12 |
| GET /cycles/{cycle}/results | published results or authorized draft view | report 13 |
| POST /reports/exports | validated filter + version/as-of -> job id | export 13 |
| GET /jobs/{job} | scoped state/result link | creator or authorized 07+ |
| GET /files/{file} | authorized stream or short signed URL | resource scope |
This is representative contract inventory, full OpenAPI during module implementation. UI CRUD pages use Inertia named routes and FormRequest/Policy, JSON for autosave, dependent filters, async progress. POST and other non-idempotent commands use Idempotency-Key where retries expected; scope by actor+action+resource, payload fingerprint, same response on retry; differing payload -> 409. Save answer PUT requires optimistic version with conflict handling and idempotent retry; serialize client requests or sequence per attempt; server lock/state/deadline recheck before commit. Submit retry returns receipt even if subsequently expired for same accepted key; no double grading. Never send correct answer/explanation until publishing policy allows. No formula execution from user input.
## Versioning
Additive optional fields minor compatible; breaking change new version; DTO tests, docs/examples synthetic. External token integration disabled v1 unless approved; no self-issued token/localStorage portal. Response policies checked even for cached/export data. Request log metadata redacted. API contract names subject to schema and business confirmation, not deployed.
