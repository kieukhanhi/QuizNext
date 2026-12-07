# CI verification — Phase 10
Phase 09 accepted after exact-SHA CI 47021541822 success. Existing QuizNext Core CI runs PHP syntax, TypeScript/Vite build, isolated SQLite and MySQL 8.4, Playwright, dependency audit, Pint/PHPStan and reviewed locks. New feature tests: template validation/immutable revisions, assignment scope, exemption, stale edits, invalid scale, rejection and retry, approval separation, employee result privacy, external decimal score/revisions, CSV atomicity, scope and lock/deadline, production guard. New browser test covers real template creation, assignment, save/reload/submit and performance record/approve. No PASS claim until actual CI for final proposed SHA.

CI 47024387299 on 27d6927: TypeScript detected Inertia useForm reserved submit field. Renamed request field to submit_review in backend, UI and tests. PHP lint/static gates passed on that run; later gates skipped by CI after build failure. Retest required.

Added server-validated read-only CSV preview, content digest, and full revalidation/rollback at import; test preview does not write, rejects invalid CSV and changed content. AttitudeScoreSource exposes approved raw score and maximum without cross-module writes.

Final CI 47025120707 SUCCESS on ea1efb61d532fe6a5d2d007ed799f3b2c3ae4af7: 41/41 (2231 assertions) each SQLite/MySQL; 12/12 Playwright; all required gates PASS. Owner accepted Phase 10 on 2026-12-03.
