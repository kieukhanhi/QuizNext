# Application orchestration & domain rules
## 1. Start and complete exam
```mermaid
sequenceDiagram
 participant U as Employee UI
 participant Q as Quiz application
 participant E as Evaluation contract
 participant B as QuestionBank contract
 participant D as Transaction store
 U->>Q: Start attempt with retry key
 Q->>E: Check eligibility and cycle
 Q->>B: Read versioned candidate pool
 Q->>D: Lock participant and revalidate; store snapshot and deadline
 D-->>Q: Commit
 Q-->>U: Attempt and server time
 U->>Q: Save answer with version
 Q->>D: Lock attempt; check owner state deadline; persist
 D-->>Q: Commit
 Q-->>U: Acknowledged version
 U->>Q: Submit or expire
 Q->>D: Finalize once; grade snapshot; audit and outbox
 D-->>Q: Commit
 Q-->>U: Receipt
```
Start eligibility and candidate versions read consistently; if insufficient pool fail without starting. Cycle/participant lock ordering defined in 04/09; store question version, text/options/answer key internally and media references; IDs unique in snapshot. Expiry server clock, guard each write even if scheduler delayed. Save acknowledgment only after commit. Submit grading synchronous for legacy choice questions, consolidated scoring later; if manual question types approved later, separate grading state. Retake new attempt, original immutable, policy unresolved Q04. No automatically delete attitude results.
## 2. Assessment and approval
Evaluation assignment -> Assessment draft -> submit -> Workflow creates instance under same application transaction -> authorized reviewer decision -> owning module transition + workflow action + audit/outbox in same DB transaction. Reject returns to correction state; resubmit new revision. Do not assume every role goes through identical steps. Direct-confirm branch and 9 criteria/360 scale subject to Q05/Q06. Workflow handler registry binds target owner; owner enforces state, version, cycle lock. Workflow cannot directly update assessment/score tables.
## 3. Scoring
Read versioned knowledge grade, approved attitude and performance inputs, eligibility and rule version via public read contracts -> pure Scoring evaluator -> save result with input IDs/versions and intermediate values -> approval/publish -> reporting projection. Missing/ambiguous inputs return incomplete/error, never silently zero unless approved rule. Historical imported final results stored as original version/provenance, not recomputed automatically. A/B formula unresolved; characterization tests for both and explicit approval before selecting. Decimal precision/rounding at 04/11. One canonical source for UI/Excel; published revision immutable; adjustment new revision.
## 4. Import/export
Upload private -> validate preview -> user confirms -> enqueue job -> owner module validates and writes bounded chunks with idempotent source key -> job report and audit. No partial success hidden; agreed atomic batch vs chunk policy per module. Re-authorize actor at execution; permission revocation cancels access. Export job scope and filters fixed, snapshot/as-of version, reauthorize on download; safe Excel cell types, signed link expiry.
## 5. Passport
Period/task/eligibility separate from Evaluation, organization scope; submit -> feedback/confirm per task policy; completion rule versioned; reporting uses confirmed submissions, not inferred evaluation score. Q07 calendar/threshold remains open. Notifications after commit only; no mail send in transaction.
## 6. Transaction and consistency
Same DB connection for atomic owner changes + audit + outbox. Application coordinator handles multi-module command by contract; lock in stable order, retry deadlock bounded, no network/SMTP in transaction. Read contracts return immutable DTOs with revision; no lazy foreign model. Eventual consistency only for notification/read projection/export, never authoritative deadline, permissions, published score or submission receipt. Projection lag visible; report export and UI reference same revision. Cache keyed scope/cycle/version, invalidation after commit; security-critical checks authoritative, no stale grants. Tests cover rollback, races, retries, cycle lock, missing data.
