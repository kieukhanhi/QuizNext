# Environments, deployment and nonfunctional design
## Development / CI / Staging / Production
| Environment | Target | Data & controls |
|---|---|---|
| Local | Windows native PHP/Composer/Node/MySQL or WSL2, Vite dev server | .env local, synthetic seed, mail capture/log, no production credentials |
| CI | GitHub Actions Linux pinned toolchain; disposable MySQL 8.4 service | synthetic, composer/npm lockfiles, least permissions, tests, no prod secrets |
| Staging | same PHP/MySQL major, Nginx/PHP-FPM + worker/scheduler | isolated DB/storage, protected access, mail sandbox, synthetic or approved anonymized snapshot |
| Production | Linux + Nginx HTTPS + PHP-FPM, MySQL, private storage, supervised workers, scheduler | separate env/secrets/DB accounts, backups/monitoring, APP_DEBUG=false |
Windows option is convenience not a confirmed host requirement; no Docker requirement, can add Compose if approved. Confirm OS, CPU/RAM, PHP extensions (PDO MySQL, mbstring, OpenSSL, XML, ctype, fileinfo, zip, GD as dependency requires), Composer, Node supported Vite version, disk/storage, TLS and SMTP before scaffold/production. No environment provisioned.
```mermaid
flowchart TD
 G[GitHub develop and main] --> CI[CI test and build]
 CI --> A[Immutable release artifact]
 A --> ST[Staging]
 ST -->|approved promotion| PR[Production Nginx PHP-FPM]
 PR --> DB[(MySQL QuizNext)]
 PR --> PS[Private storage]
 PR --> Q[Supervised workers]
 Q --> DB
 Q --> MS[SMTP]
 C[CLI Scheduler] --> Q
 DB --> BK[Encrypted isolated backup]
```
Build once per release; composer install from lockfile, npm ci/build, environment config not baked; document root public/ only; no public storage for sensitive files. Release promotion after approval, deployment health/smoke, reload workers, scheduler version compatibility, migrations only authorized on target with backup/rollback. Health liveness no sensitive data, readiness verifies DB/storage/queue as appropriate; protected diagnostic access. HTTP/worker DB accounts least privilege; migration account separate. NTP/time UTC. Horizontal scale optional; shared session/cache/lock/storage required before multi-node; database queue/cache/session initial only if benchmark acceptable.
## CI gates (planned 05)
composer validate/audit, npm ci/audit, lint PHP (Pint), static analysis (PHPStan/Larastan compatible), TS typecheck/ESLint, frontend build, unit/feature/architecture, MySQL integration, secret scan, browser smoke as UI available. No bypass high/critical known risk without approved bounded exception; no production deployment from untrusted PR. Dependency compatibility verify before pin; maintain patch schedule and release docs. CI not yet configured.
## Capacity & SLO hypotheses (not guaranteed)
Q10: number employees, peak concurrent start/autosave/submit, data volumes and host capacity unknown. Provisional scenarios 100/300/500 concurrent candidates (test tiers, not customer load). Example 300 users saving every 15 s -> ~20 save req/s average, bursts of start/submit separately test; not actual measured traffic. Initial acceptance targets proposed p95 interactive read <500 ms, autosave <500 ms under agreed workload, submit <2 s for legacy automatic grading, error rate <1% excluding expected 4xx, no lost acknowledged answers, no duplicate finalization. Measure DB locks, p95/p99, queue lag, CPU/memory and storage; adjust after test. RPO 24h/RTO 4h initial security design not sufficient guarantee during exam; evaluate point-in-time recovery and tighter targets before go-live. No benchmark conducted.
## Operations
Structured request logs/correlation, security audit, metrics (request latency/error, DB connections/locks, worker failures/outbox lag, scheduler heartbeat, disk and backup), redacted alerts. Incident runbook + authorized owner; no secrets in logs. Cutover: approved migration dry run -> reconcile -> backup + freeze legacy writes -> final delta -> verify -> switch -> rollback runbook with data reconciliation if new writes. No dual write / active legacy bridge by default. Legacy remains read-only reference during migration; not modify in this step. No promise of zero downtime without proven strategy.
