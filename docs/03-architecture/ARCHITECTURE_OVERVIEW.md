# QuizNext Architecture — Bước 03
Ngày 2026-12-02. Trạng thái: proposed for acceptance. Nguồn: PROJECT_PLAN, Bước 01 đã nghiệm thu, Bước 02 đã nghiệm thu; legacy baseline 6e6f240b7c2f74e4fcead6c4693a9871277fc1c7. Chỉ tài liệu, chưa code, migration, kết nối database hoặc triển khai.
## Architecture drivers
Parity nghiệp vụ đã duyệt; security by default; kỳ đánh giá độc lập; snapshot bất biến; một nguồn kết quả; responsive; dễ phát triển và vận hành; tránh phân tán quá sớm. Không tự quyết các Q01–Q12. Không sao chép Controller/Smarty/vendor legacy.
## System context
```mermaid
flowchart LR
 E[Employee] --> B[Browser]
 H[HR or Manager or Admin] --> B
 B -->|HTTPS same origin| Q[QuizNext Laravel + Inertia Vue]
 Q --> D[(MySQL QuizNext)]
 Q --> F[Private storage]
 Q --> J[Queue workers and scheduler]
 J --> M[Mail provider]
 J --> D
 L[Legacy protected snapshot] -. approved migration only .-> D
 X[HRM ERP SSO future] -. separately approved .-> Q
```
Một repo, release artifact và application runtime, nhiều process (HTTP, worker, scheduler) dùng cùng phiên bản source. Không đồng nghĩa một process. DB cùng instance/schema mới, owner logic từng module. Không remote call giữa modules. Legacy chỉ nguồn đối chiếu/migration read-only; không phụ thuộc vào legacy trong runtime.
## Container/component view
```mermaid
flowchart TD
 U[Admin and Employee Vue pages] --> W[Web Inertia and JSON controllers]
 W --> S[Session CSRF validation and policies]
 S --> A[Application use cases]
 A --> D[Domain rules and public contracts]
 D --> P[Repository ports]
 P --> I[Eloquent and MySQL]
 A --> O[Audit and transactional outbox]
 O --> J[Worker and scheduler]
 J --> F[Private files and mail]
```
Presentation: controllers, FormRequests, policies, response resources, Inertia page props; không nghiệp vụ, không query raw. Application: use case/transaction orchestration, permission/actor context, gọi contract; Domain: entity/value object/rules không HTTP/DB; Infrastructure: Eloquent, repository adapters, mail/files/queue. CRUD nhỏ được dùng service + Eloquent trong module, không ép mỗi table có interface; domain logic quan trọng phải unit-test độc lập. Không base controller chứa logic nghiệp vụ chung.
## Runtime boundaries
Auth/session same-origin; scope theo action/resource/cycle; UI chỉ để trải nghiệm. Server kiểm soát điểm/thời gian. Transaction cho mutation và audit/outbox. Không gửi answer key trước khi được phép; private files, expiring downloads. Read model cho analytics có freshness/version; kết quả đã publish là source of truth. Cache chỉ tăng tốc, không quyết định quyền/điểm.
## Technology baseline
| Layer | Target | Gate |
|---|---|---|
| PHP | 8.5 (8.3–8.5 Laravel 13 hỗ trợ) | composer platform check + extensions ở 05 |
| Framework | Laravel 13.x, Vue starter kit | lockfiles, scaffold review |
| UI | Vue 3 Composition API, TypeScript, Inertia 3, Tailwind, shadcn-vue, Vite | lock versions, build/typecheck |
| Data | MySQL 8.4 LTS, InnoDB, utf8mb4, UTC storage | schema ở 04, integration tests cùng DB |
| Queue/cache/session | database drivers ban đầu nếu phù hợp; Redis tùy benchmark | load and failure tests |
| Table/chart/export | TanStack Table, ECharts, PhpSpreadsheet | compatible versions and license review |
| Tests | Pest/PHPUnit, frontend component tests, Playwright | CI gates |
| Deploy | Linux Nginx/PHP-FPM + worker + scheduler | host verify in 05/15 |
Laravel official refs kiểm tra 2026-12-02: https://laravel.com/php/docs/13.x/releases ; https://laravel.com/php/docs/13.x/starter-kits ; https://laravel.com/php/docs/13.x/queues . Laravel 13 supports PHP 8.3–8.5, security support listed to 2028-03-17. Starter kit Vue uses Inertia/Vue/TS/Tailwind/shadcn-vue; choose version at scaffold, not install now. Các package bên thứ ba/host chưa được chạy resolver. Không cam kết version cụ thể trước bước 05.
## Quality attributes
Correctness: results reproducible by version; active attempt autosave acknowledgment must be durable. Security: deny default, no secrets/PII in Git; legacy containment outstanding. Availability: no email/report in critical write path; retries/idempotency; recoverable backups. Maintainability: module contracts, small tests, no cross-module model imports. Performance: server pagination, batch reads, indexes after 04, load profile TBD. Accessibility: keyboard, focus, error states, responsive mobile.
## Delivery map
Module catalog, source structure, API contract, interaction/data ownership, events/jobs, navigation, environments, conventions/test, ADR. Bước 04 nhận owner + invariant + logical entity constraints; 05 nhận scaffold/CI requirements; 06 nhận UI structure; 07–13 business delivery; 14 migration/load/UAT; 15 cutover. Không tạo schema thực tế trong bước 03.
