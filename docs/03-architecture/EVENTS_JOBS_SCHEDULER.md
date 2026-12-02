# Events, jobs and scheduler
## Event contract
Domain events describe facts, not commands. Contract owned by producer; IDs, schema_version, occurred_at UTC, correlation_id, actor_id nullable, resource_id/revision, cycle_id if applicable; payload minimal, no answer key/password/PII. Internal sync validation/atomic writes in application action; critical business facts persisted in transactional outbox alongside mutation (schema at 04). Relay after commit with leased claims; mark delivered only after queue accepts; repeated publish possible, consumer dedupe by event id + handler. For best-effort noncritical jobs Laravel after_commit avoids precommit work but not crash gap; no guarantee exactly-once. All retryable consumers idempotent.
| Event | Producer | Consumer / effect |
|---|---|---|
| EmployeeStatusChanged | Organization | Identity revoke if applicable, Reporting projection |
| RoleGrantChanged | Identity | audit/cache invalidation; authoritative checks immediate |
| EvaluationActivated/Locked | Evaluation | Reporting, Notification |
| AttemptStarted | Quiz | Reporting progress |
| AttemptFinalized | Quiz | Scoring input availability, Reporting |
| RetakeGranted | Quiz | Notification, Reporting |
| AssessmentApproved | Assessment | Scoring, Reporting |
| PerformanceApproved | Performance | Scoring, Reporting |
| EvaluationResultPublished | Scoring | Reporting, Notification |
| PassportSubmissionConfirmed | Passport | Reporting, Notification |
| ExportReady/Failed | Reporting | Notification |
## Jobs
| Queue | Job | Guarantee |
|---|---|---|
| critical | ExpireDueAttempts | lock/state/deadline guard, idempotent; request path always guards expiry |
| critical | RelayOutbox | lease/retry, at-least-once |
| default | RebuildProjection | upsert by resource/version, ignore stale event |
| default | RecalculateDraftResult | idempotent versioned inputs, no auto publish |
| imports | ProcessImport | chunk/checkpoint, row errors, auth recheck |
| exports | GenerateExport | snapshot+scope, private artifact, expiry |
| mail | SendNotification | delivery key and retry, respect provider idempotency; ambiguous SMTP result may duplicate, reconcile |
Separate worker pools/limits so exports/mail cannot starve exam actions. Database queue initial candidate, Redis optional after benchmark. Retry backoff e.g. 30s/2m/10m, max attempts and timeouts per job; worker timeout shorter than retry_after, ensure lock TTL appropriate; record failed jobs, alerts, operator retry with audit. No PII in serialized payload, use IDs; service identity least privilege. Monitor queue age/failures and projection lag.
## Scheduler (candidate frequencies, not deployed)
- Every minute: outbox relay sweep and expire due attempts; scheduler duplicate prevention via distributed lock when scaled. Expiry not dependent on cron.
- Every 5 minutes: pending notification/failed job health checks; no resend without dedupe.
- Daily: configured Passport reminder and export cleanup; no hardcoded date until Q07.
- Daily: backup outside app scheduler or managed service; verified restore plan 14/15.
- Reconciliation task periodically for projection/outbox backlog; no auto change published results.
Scheduler CLI only, single elected scheduler (or onOneServer with shared cache); prevent overlap; use UTC scheduler and business timezone setting per period. No open web cron route. Worker/scheduler health and deployment restart procedures at 15.
Reference Laravel 13 queues: https://laravel.com/php/docs/13.x/queues ; after_commit behavior verified from official docs 2026-12-02. No queue started in this step.
