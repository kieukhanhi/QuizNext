# Laravel & Vue source layout — proposed
Keep Laravel conventions, one Composer autoload App namespace, one frontend Vite build. Do not introduce module package framework unless justified.
```text
QuizNext/
  app/
    Modules/
      Identity/
      Organization/
      Evaluation/
      QuestionBank/
      Quiz/
      Assessment/
      Performance/
      Scoring/
      Workflow/
      Passport/
      Notification/
      Support/
      Reporting/
    Shared/
      Contracts/         # Clock, ActorContext, AuditWriter
      DTO/
      Exceptions/
      Infrastructure/    # technical adapters, outbox
      Http/              # middleware/error resources
    Providers/
      AppServiceProvider.php
      ModuleServiceProvider.php
  bootstrap/
  config/
  database/
    migrations/          # ordered global ledger, owner documented
    factories/
    seeders/             # synthetic only
  resources/
    js/
      app.ts
      components/ui/
      components/shared/
      layouts/
      pages/
        Admin/
        Employee/
        Auth/
      modules/           # feature components/composables/types
      composables/
      lib/
      types/
    css/
    views/app.blade.php  # Inertia root
  routes/
    web.php
    api.php              # register only when needed
    console.php
  tests/
    Unit/Modules/
    Feature/Modules/
    Architecture/
    Integration/
    Browser/
  docs/
  public/
  storage/
  .github/workflows/
  .env.example
  composer.json
  composer.lock
  package.json
  package-lock.json
```
Folders under app/Modules/Quiz (same pattern as needed per module):
```text
Contracts/               # public interfaces, DTOs, events
Domain/                  # rules, enum, value objects, repository ports
Application/Actions/     # StartAttempt, SaveAnswer, SubmitAttempt
Application/Queries/
Infrastructure/Persistence/Models/
Infrastructure/Persistence/Repositories/
Infrastructure/Jobs/
Http/Controllers/
Http/Requests/
Http/Resources/
Http/Policies/
routes/web.php
QuizServiceProvider.php
```
Example names only, not actual files. Controllers call use case; request validates shape, policy validates actor/resource, action validates business state and manages transaction, domain rule computes, adapter persists, resource serializes allowlist. Cross-module interface bound by provider. Provider registers routes/named prefix and policies/listeners; root ModuleServiceProvider registers modules in dependency order. No automatic reflection/scan needed. No duplicate routing registration. Config via config() only, env() only in config.
Vue pages map to Inertia response names; page orchestration calls module composables; shared UI design system via props, typed emit and slots. Grid with server pagination/filter/sort, route query state; do not fetch all PII. No separate Vue Router for app navigation, no raw HTML by default, no business scores/permissions computed in browser. Reusable components not generic CRUD engine that bypasses policy. Generated typed contracts/OpenAPI for JSON later, not manually duplicate backend rules.
Stage 05 scaffold: starter kit auth review, module providers, routing, errors, basic health/logging/CI, placeholders for module scaffolding only; no migration of production data. Phase 06 shared components/layout. Test folder mapping and docs conventions enforced.
