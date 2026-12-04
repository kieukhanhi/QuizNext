# Báo cáo nghiệm thu kỹ thuật — 14.8
Ngày kiểm tra: 2026-12-03. Evidence verified for exact SHA 2f11d736d69c84a83b30bb37123339ca952e4002, PR #15 still draft. Push CI #117 (47060345058) and PR CI #118 (47060353964): completed success. PR job 144094011788 checked. This is evidence for that commit, not a claim that later commits passed.
- https://github.com/kieukhanhi/QuizNext/actions/runs/47060345058
- https://github.com/kieukhanhi/QuizNext/actions/runs/47060353964
| Gate | Actual #118 evidence |
|---|---|
| PHP syntax, TypeScript/build | PASS |
| SQLite PHPUnit | 54 passed, 3560 assertions |
| MySQL 8.4 isolated PHPUnit | 54 passed, 3560 assertions |
| Python migration | 14 tests in 24.992s, PASS |
| Playwright | 15 passed (12.0s) |
| Composer/NPM audit | No security vulnerability advisories found / 0 vulnerabilities |
| Pint, PHPStan, committed locks | PASS |
| Staging smoke 5,016 rows | 0.547s |
| Full ETL 5,006 rows | staging 0.543s; native 1.844s; reconciliation incl. replay 3.164s; 8 readonly checks/4 workers 8.119s; summed 13.670s, below 120s smoke threshold |
| Paired synthetic backup/restore | test suite PASS (17 JSONLs + 2 SQLite DBs) |
No actual MySQL ETL or MySQL backup/restore tested: MySQL test suite is application functional/schema testing. Browser CI is smoke, no production endpoint. Audit is point-in-time dependency advisory check, not proof of no vulnerabilities. Log also contains Node url.parse deprecation; track dependency tooling, not a failure in this run.
## Traceability by phase
| Phase | Evidence and status |
|---|---|
| 01 Business Analysis | accepted design / legacy mapping; actual policy Q01–Q12 still open where applicable |
| 02 Security | accepted design; feature/security regressions run; full pentest, MFA, production controls pending |
| 03 Architecture | accepted design; ModuleRegistryTest, core smoke; deployment architecture unvalidated |
| 04 Database | accepted schema; CoreDatabaseTest + domain tests on both engines; actual legacy DDL and migration unresolved |
| 05 Core | smoke, envelope, event dedupe, syntax/build/locks PASS |
| 06 UI | UiPreviewTest + browser smoke PASS; manual UX/accessibility UAT pending |
| 07 Organization | OrganizationIdentityTest + identity browser PASS; actual title/scope and mail/MFA pending |
| 08 Evaluation | EvaluationEngineTest + browser PASS; actual calendar/eligibility pending |
| 09 Quiz | QuizEngineTest + browser PASS; historical version/retake/time semantics pending |
| 10 Assessment | AssessmentPerformanceTest + browser PASS; actual template/KPI/reviewer policy pending |
| 11 Scoring | ScoringWorkflowTest + browser PASS; official formula NOT APPROVED |
| 12 Passport | PassportNotificationTest + browser PASS; period/threshold/mail/evidence operations pending |
| 13 Reporting | ReportingTest + browser PASS; Excel desktop, volume and legacy reporting UAT pending |
| 14 Migration | 17 source routes, 14 Python tests PASS; real source/field coverage, archive and MySQL ETL pending |
## Acceptance state
Technical synthetic rehearsal evidence PASS at above SHA. Manual UAT 0/42 executed by this work; 42 NOT_RUN. Final project owner acceptance NOT GIVEN. Release readiness NO-GO. New documentation commit must have its own CI. No changes to Quiz or production DB. No deployment. See [UAT matrix](UAT_MATRIX.md), [release gates](RELEASE_READINESS.md).
