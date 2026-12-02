# Module catalog & ownership
Mỗi module có public Contracts/DTO, application use cases, domain rules khi cần và infrastructure adapters. Không để module khác write table của mình. Migrations tập trung, review owner. Module code không gọi HTTP nội bộ. Shared là technical building blocks, không business God Service.
| Module | Trách nhiệm và dữ liệu logic sở hữu (chưa phải schema) | Public capabilities | Giai đoạn / mapping |
|---|---|---|---|
| Identity | account, session, credentials, role, permission, grants | ActorContext, can, account provision/revoke | 07 F01 |
| Organization | employee, position, org unit, manager relations, eligibility attributes | employee summary, scope resolver, membership | 07 F02/F03 |
| Evaluation | cycle, participant, assignment, configuration lifecycle | participant eligibility, cycle version/lock | 08 F05 |
| QuestionBank | category, question, option, immutable version, media refs | select versioned candidates, read question snapshot | 09 F06/F07 |
| Quiz | exam blueprint/version, attempt, answers, result, retake grant | start/save/submit/expire/knowledge result | 09 F08–F10 |
| Assessment | attitude template/version, criteria, review, answers | review, approval transition, attitude result | 10 F11/F12 |
| Performance | imported/manual sales score and history; KPI extension later | import/adjust/read approved sales input | 10 F13 |
| Scoring | formula versions, rating scale, consolidated result/version | calculate, simulate, publish, read result | 11 F14 |
| Workflow | approval instance/step/action and assignment orchestration | request/advance/return; no direct foreign table writes | 11 F12/F14 |
| Passport | period, task/version, submission, feedback | task eligibility, submit, confirm, progress | 12 F16/F17 |
| Notification | templates/preferences/delivery status, inbox | enqueue notification, delivery receipt | 12 F19 |
| Support | feedback, help articles/video metadata | submit/respond, scoped help | 12 F20/F21 |
| Reporting | projections, report definitions, export jobs/artifacts | scoped read, dashboard, Excel | 13 F04/F14/F15/F18 |
| Platform (Shared/Infrastructure) | audit, storage, queue/outbox, technical clock, config, error/correlation | AuditWriter, Clock, Storage, EventPublisher | 05/throughout |
Migration adapter at 14 F23: reads approved protected snapshot only, invokes module import contracts; tracks source identity/crosswalk/checkpoints/errors. F22 stays unresolved; no automatic transfer of debug/code duplicates or undefined article/view.
## Dependency direction (consumer -> provider contract)
Identity can consult Organization read contract for scope; Organization may emit EmployeeStatusChanged; it never calls Identity directly (avoids cycle); Identity consumes event/revalidates account state on auth. Evaluation -> Organization. QuestionBank independent of Evaluation/Quiz (group filter via supplied approved criteria). Quiz -> Evaluation, QuestionBank. Assessment/Performance -> Evaluation, Organization. Scoring -> Evaluation and published result read contracts of Quiz/Assessment/Performance. Workflow -> Identity/Organization/Evaluation read contracts; module-specific transitions executed by owning module through application orchestration/registered handler, not import models. Passport -> Organization; independent from evaluation unless future approved. Notification -> consumes events/reads recipient contract; never updates source module. Support -> Identity/Organization. Reporting -> read contracts/projections only, not write or scoring recalculation. All may use Shared primitives, Shared may not import business modules.
```mermaid
flowchart TD
 I[Identity] --> O[Organization]
 E[Evaluation] --> O
 Q[Quiz] --> E
 Q --> B[QuestionBank]
 A[Assessment] --> E
 P[Performance] --> E
 S[Scoring] --> Q
 S --> A
 S --> P
 S --> E
 W[Workflow] --> O
 W --> E
 W --> I
 H[Passport] --> O
 R[Reporting] --> S
 R --> Q
 R --> A
 R --> P
 R --> H
 N[Notification] -. events .-> O
 U[Support] --> I
```
Arrows omit shared dependencies and runtime subscriptions. Async events use primitive IDs/version and consumer resolves via contract; do not create compile-time circular references. Composition root registers adapter/handler bindings. Dependency graph must be tested; no cross-module controller/model import. Direct cross-module read through a Reporting-owned SQL projection only by documented ADR and read-only DB view/adapter, with same authorization, not arbitrary query. No automatic write via foreign Eloquent relations.
## Ownership and invariants
Evaluation owns cycle lock/participant; all write use cases guard cycle state at transaction boundary. Quiz owns attempt state, authoritative deadline, per-question answer and knowledge grade; Scoring owns consolidated score only. Assessment/Performance own approved inputs; Workflow owns approval route/actions, not outcome data. On confirmation a coordinator invokes workflow and target module transition in one transaction; when modules not yet available use local contract stub test only, not production bypass. Reporting uses Scoring published results and versioned inputs; exports same snapshot. Changes after publish require new revision and approval, not overwrite. Passport period/year separate and not included in score unless approved.
## Stage dependencies
05 shared technical substrate; 06 layout/components; 07 identity/org; 08 cycle; 09 quiz/bank; 10 assessment/performance (review states without unapproved publishing until 11); 11 workflow/scoring; 12 Passport/notification/support; 13 reporting; 14 migration. No actual module or schema in this step.
