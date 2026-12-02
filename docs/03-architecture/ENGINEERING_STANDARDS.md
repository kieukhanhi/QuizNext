# Engineering standards and acceptance
## Conventions
PSR-4 namespaces App\\Modules\\{Module}, PSR-12/Pint, PHP strict types for domain/application where appropriate, typed parameters/returns and immutable DTOs; snake_case DB/JSON; PascalCase classes, camelCase methods/TS variables; route names admin.module.action, employee.module.action. Enum/string codes stable, translations separate. No magic score/status/role; rules versioned and verified. Prefer small actions, explicit dependency injection, no global helper for business logic. Do not create abstraction per CRUD unnecessarily. All input validated, write policies rechecked, no mass assignment unchecked, transaction for invariant. No raw SQL from request; sorting allowlisted. Logs use correlation IDs; no PII/secret.
## Test strategy
| Layer | Test | Examples |
|---|---|---|
| Unit | domain rules without DB | grading snapshot, eligibility, rounding, state transitions |
| Architecture | dependency boundaries | no cross-module model/controller, Shared no business imports, graph acyclic for direct contracts |
| Feature | Laravel HTTP/use case | auth, validation, scope, status/error shape |
| Integration | real MySQL same major, transaction/concurrency | idempotency, locks, FK/unique after 04, audit/outbox |
| Contract | DTO/JSON schema | producer/consumer compatibility, no answer key in response |
| UI | component + Playwright | focus, mobile, quiz autosave/reconnect, export |
| Security | 28 cases Bước 02 | SAST/SCA/authorized staging |
| Migration/UAT/load | 14 | counts, missing/orphans, historical score, peak exam |
Synthetic fixture builder; no legacy dump in tests. Avoid SQLite-only tests for locking/MySQL behavior. Regression for both conflicting formulas before owner decision; test approved rule once selected. Avoid asserting implementation details when possible. Each PR tests applicable domain/state/permission and documents actual execution; no claim PASS if not run.
## Git process
main accepted release baseline; develop integrates accepted phases; feature/phase-XX-name, PR reviewed/merged only after user acceptance. Current main remains original project plan, no premature release promotion. Conventional commits, lockfile in same commit as dependency change, README/docs status/decision updates. No force push or legacy mutation. Code review check scope, security, data owner, migration rollback, tests, logging, performance. Repository is public as last checked; no sensitive evidence, private data or secrets. Private conversion/rotation unresolved S05.
## Step 03 acceptance checklist
| Item | Evidence | Status |
|---|---|---|
| 3.1 Modular Monolith | ARCHITECTURE_OVERVIEW + ADR | designed |
| 3.2 Module boundaries | MODULE_BOUNDARIES | designed |
| 3.3 Source structure | SOURCE_STRUCTURE | designed |
| 3.4 Domain/Application service | INTER_MODULE_WORKFLOWS + MODULE_BOUNDARIES | designed |
| 3.5 API | API_CONTRACT | draft contract |
| 3.6 Event/Job | EVENTS_JOBS_SCHEDULER | designed |
| 3.7 Navigation | NAVIGATION_AND_UI | proposed |
| 3.8 Coding conventions/testing | ENGINEERING_STANDARDS | designed |
| 3.9 Environments | ENVIRONMENTS_AND_DEPLOYMENT | proposed |
Handoff 04: owner entity catalog, PK/FK/unique/index design, state/version, transaction/lock order, outbox and audit, migration crosswalk, no schema modification yet. Unknown Q01–Q12 not decided; keep open. Runtime feasibility/dependency resolution at 05; UI approval 06; permissions 07; scoring/workflow 11; load/UAT 14. No application or business code created, no tests run, no database touched. Review docs, accept architecture or request corrections. Do not start 04 before approval.
