# Bước 08 — CI verification
Use existing QuizNext Core CI workflow (no duplicate). PHP syntax, dependency locks, Vue typecheck/build, isolated SQLite and MySQL 8.4, Playwright with synthetic CI-only fixture, dependency audit, Pint and PHPStan. EvaluationEngineTest covers revision conflict, copy isolation, invalid windows, duplicate enrollment, cross-cycle writes, exemption constraints, lifecycle and lock, component window contract, self scope and unauthorized writes, guest and production guard. Browser test covers real login/create/revision/copy/persistence. Test source not a PASS claim. Record exact SHA/run outcome before acceptance. No production database used. UAT, concurrent load/rollback, complete manager-scope matrix and future engine integration remain open.

Intermediate CI 46909703321 on fa900ba: dependency install, PHP syntax, TypeScript/build, SQLite and MySQL (23 tests / 1111 assertions each), existing browser suite and audit PASS; PHPStan PASS; Pint reported one missing blank line, fixed. New evaluation-specific tests still need exact-SHA final verification.

CI 46910066514 on d751e8c: SQLite 27 passed / 1 failed (1208 assertions); all lifecycle/scope tests passed, guest production guard returned 302 rather than immediate 404. Fix middleware priority to run DevelopmentOnly before authentication; no security check removed. Pint blank line corrected in c4c6d2e. PHPStan PASS. Retest required.

Final CI 46910470534 and 46910486251 SUCCESS on 8c5ccd328ca83dd59eb78dcdad576a0d5d10626f. All required gates passed. No production deployment.
