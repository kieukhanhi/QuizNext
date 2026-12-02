# ADR register — all proposed for Bước 03 acceptance
| ADR | Decision | Alternatives / rationale / consequence |
|---|---|---|
| ADR-001 | Modular Monolith | vs microservices or flat MVC: one deployment/transaction, clearer ownership, less operations; enforce boundaries, later extraction possible |
| ADR-002 | Laravel 13 + Vue/Inertia 3 same origin | vs separate SPA API: fewer deployments/auth complexity; UI and backend released together; JSON internal for runtime |
| ADR-003 | Pragmatic layers and module contracts | vs strict DDD every CRUD or cross-model imports: test core domain, simple CRUD inside owner, explicit public DTO, composition root |
| ADR-004 | Single MySQL new DB, logical table ownership | vs DB per module: atomic multi-owner operations; forbid external writes; physical design 04; no DB mutation now |
| ADR-005 | Authoritative server and immutable snapshots | client timer/scoring or live bank ref rejected; versioned deadline/grade/results; retake new attempt, policy pending |
| ADR-006 | Scoring canonical published result | vs report calculating ad hoc: consistent export, rule/input versions; original legacy preserved, Q01 unresolved |
| ADR-007 | Workflow orchestration | vs duplicated approval branches: shared step/action with owner transition; atomic coordinator; Q05 unresolved |
| ADR-008 | Transactional outbox + idempotent jobs | vs sync mail or only after_commit: durable critical facts, at-least-once, extra relay/dedupe tables 04; simple noncritical jobs after commit |
| ADR-009 | DB queue/cache/session initially subject to benchmark | vs Redis required day 1: lower ops; monitor contention, shared locks; scale Redis when needed |
| ADR-010 | RBAC+scope and private storage | vs title/menu permission: consistent policy/list/export/worker checks; scope mapping 07, no real data Git |
| ADR-011 | Reporting projections | vs N+1 and direct mutation: read-only scoped versioned results, disclose freshness; no scoring in report |
| ADR-012 | CI and isolated environments | vs direct deploy: reproducible locked build, synthetic tests, UAT and rollback; no automatic production before approval |
| ADR-013 | Migration via separate approved ETL | vs shared live legacy DB/dual writes: preserve legacy, crosswalk, reconcile, freeze/cutover; historical data exceptions 04/14 |
| ADR-014 | UI design system | vs legacy Smarty or generic metadata engine: consistent components and business-specific flows; no parallel old UI in QuizNext |
| ADR-015 | No unapproved scope expansion | multi-tenant, SSO, ERP, 360, advanced KPI, extra question types deferred; contract extension points only |
## Open decisions
Q01 formula/rating, Q02 exemptions, Q03 active cycle policy, Q04 retake, Q05 role/approval, Q06 attitude scale, Q07 Passport, Q08 deadline/resume, Q09 missing objects, Q10 capacity/host/retention, Q11 legacy containment, Q12 expansion. Identity credential reset default from Security design, exact MFA/session/backup parameters not yet operationally confirmed. ID format, database schema, migration field mapping at 04. Inertia/package dependency exact versions and PHP host verified at 05. Architecture acceptance does not silently approve these business rules.
