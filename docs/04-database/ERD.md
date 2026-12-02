# ERD — logical/physical candidate
Mỗi sơ đồ theo module để dễ đọc; JSON schema catalog là nguồn chuẩn danh sách FK (kể cả composite). Cạnh từ parent đến child: 1:N mặc định, parent optional khi FK nullable; unique FK có tối đa 1 child. Mermaid chỉ hiển thị cạnh và PK/FK giản lược, không thay thế dictionary. Polymorphic references được enforce qua contract, không giả lập FK.

## Organization + Identity
```mermaid
erDiagram
  org_units {
    bigint id PK
    bigint parent_id FK
  }
  positions {
    bigint id PK

  }
  employee_groups {
    bigint id PK

  }
  employees {
    bigint id PK
    bigint org_unit_id FK
    bigint position_id FK
    bigint group_id FK
  }
  employee_manager_links {
    bigint id PK
    bigint employee_id FK
    bigint manager_id FK
  }
  users {
    bigint id PK
    bigint employee_id FK
  }
  roles {
    bigint id PK

  }
  permissions {
    bigint id PK

  }
  role_permissions {
    bigint id PK
    bigint role_id FK
    bigint permission_id FK
  }
  user_role_grants {
    bigint id PK
    bigint user_id FK
    bigint role_id FK
    bigint org_unit_id FK
    bigint granted_by FK
  }
  org_units |o--o{ org_units : "parent_id"
  org_units |o--o{ employees : "org_unit_id"
  positions |o--o{ employees : "position_id"
  employee_groups |o--o{ employees : "group_id"
  employees ||--o{ employee_manager_links : "employee_id"
  employees ||--o{ employee_manager_links : "manager_id"
  employees |o--o| users : "employee_id"
  roles ||--o{ role_permissions : "role_id"
  permissions ||--o{ role_permissions : "permission_id"
  users ||--o{ user_role_grants : "user_id"
  roles ||--o{ user_role_grants : "role_id"
  org_units |o--o{ user_role_grants : "org_unit_id"
  users |o--o{ user_role_grants : "granted_by"
```

## Evaluation + QuestionBank + Quiz
```mermaid
erDiagram
  employee_groups {
    bigint id PK

  }
  employees {
    bigint id PK

  }
  users {
    bigint id PK

  }
  evaluation_cycles {
    bigint id PK

  }
  cycle_versions {
    bigint id PK
    bigint cycle_id FK
  }
  evaluation_participants {
    bigint id PK
    bigint cycle_id FK
    bigint cycle_version_id FK
    bigint employee_id FK
    bigint group_id FK
  }
  question_categories {
    bigint id PK

  }
  questions {
    bigint id PK

  }
  question_versions {
    bigint id PK
    bigint question_id FK
    bigint category_id FK
    bigint group_id FK
    bigint prompt_file_id FK
  }
  question_options {
    bigint id PK
    bigint question_version_id FK
    bigint file_id FK
  }
  exams {
    bigint id PK
    bigint cycle_id FK
  }
  exam_versions {
    bigint id PK
    bigint exam_id FK
    bigint cycle_id FK
  }
  exam_version_groups {
    bigint id PK
    bigint exam_version_id FK
    bigint group_id FK
  }
  exam_rules {
    bigint id PK
    bigint exam_version_id FK
    bigint category_id FK
  }
  exam_attempts {
    bigint id PK
    bigint participant_id FK
    bigint cycle_id FK
    bigint exam_version_id FK
  }
  attempt_questions {
    bigint id PK
    bigint attempt_id FK
    bigint question_version_id FK
    bigint prompt_file_id FK
  }
  attempt_options {
    bigint id PK
    bigint attempt_question_id FK
    bigint file_id FK
  }
  attempt_answers {
    bigint id PK
    bigint attempt_id FK
    bigint attempt_question_id FK
    bigint selected_option_id FK
  }
  knowledge_results {
    bigint id PK
    bigint attempt_id FK
  }
  retake_grants {
    bigint id PK
    bigint participant_id FK
    bigint prior_attempt_id FK
    bigint granted_by FK
    bigint consumed_attempt_id FK
  }
  stored_files {
    bigint id PK

  }
  evaluation_cycles ||--o{ cycle_versions : "cycle_id"
  evaluation_cycles ||--o{ evaluation_participants : "cycle_id"
  cycle_versions ||--o{ evaluation_participants : "cycle_version_id_cycle_id"
  employees ||--o{ evaluation_participants : "employee_id"
  employee_groups |o--o{ evaluation_participants : "group_id"
  questions ||--o{ question_versions : "question_id"
  question_categories ||--o{ question_versions : "category_id"
  employee_groups |o--o{ question_versions : "group_id"
  stored_files |o--o{ question_versions : "prompt_file_id"
  question_versions ||--o{ question_options : "question_version_id"
  stored_files |o--o{ question_options : "file_id"
  evaluation_cycles ||--o{ exams : "cycle_id"
  exams ||--o{ exam_versions : "exam_id_cycle_id"
  exam_versions ||--o{ exam_version_groups : "exam_version_id"
  employee_groups ||--o{ exam_version_groups : "group_id"
  exam_versions ||--o{ exam_rules : "exam_version_id"
  question_categories ||--o{ exam_rules : "category_id"
  evaluation_participants ||--o{ exam_attempts : "participant_id_cycle_id"
  exam_versions |o--o{ exam_attempts : "exam_version_id_cycle_id"
  exam_attempts ||--o{ attempt_questions : "attempt_id"
  question_versions |o--o{ attempt_questions : "question_version_id"
  stored_files |o--o{ attempt_questions : "prompt_file_id"
  attempt_questions ||--o{ attempt_options : "attempt_question_id"
  stored_files |o--o{ attempt_options : "file_id"
  attempt_questions ||--o{ attempt_answers : "attempt_question_id_attempt_id"
  attempt_options |o--o{ attempt_answers : "selected_option_id_attempt_question_id"
  exam_attempts ||--o| knowledge_results : "attempt_id"
  evaluation_participants ||--o{ retake_grants : "participant_id"
  exam_attempts |o--o{ retake_grants : "prior_attempt_id_participant_id"
  exam_attempts |o--o{ retake_grants : "consumed_attempt_id_participant_id"
  users ||--o{ retake_grants : "granted_by"
```

## Assessment + Performance + Scoring + Workflow
```mermaid
erDiagram
  users {
    bigint id PK

  }
  evaluation_cycles {
    bigint id PK

  }
  evaluation_participants {
    bigint id PK

  }
  knowledge_results {
    bigint id PK

  }
  assessment_templates {
    bigint id PK

  }
  assessment_template_versions {
    bigint id PK
    bigint template_id FK
  }
  assessment_criteria {
    bigint id PK
    bigint template_version_id FK
  }
  assessments {
    bigint id PK
    bigint participant_id FK
    bigint template_version_id FK
    bigint reviewer_id FK
  }
  assessment_answers {
    bigint id PK
    bigint assessment_id FK
    bigint template_version_id FK
    bigint criterion_id FK
  }
  performance_results {
    bigint id PK
    bigint participant_id FK
    bigint recorded_by FK
  }
  scoring_rules {
    bigint id PK

  }
  scoring_rule_versions {
    bigint id PK
    bigint rule_id FK
  }
  rating_bands {
    bigint id PK
    bigint rule_version_id FK
  }
  evaluation_results {
    bigint id PK
    bigint participant_id FK
    bigint rule_version_id FK
    bigint knowledge_result_id FK
    bigint assessment_id FK
    bigint performance_result_id FK
  }
  published_result_pointers {
    bigint id PK
    bigint participant_id FK
    bigint result_id FK
  }
  workflow_templates {
    bigint id PK

  }
  workflow_versions {
    bigint id PK
    bigint template_id FK
  }
  workflow_instances {
    bigint id PK
    bigint workflow_version_id FK
    bigint cycle_id FK
  }
  workflow_actions {
    bigint id PK
    bigint instance_id FK
    bigint actor_id FK
  }
  assessment_templates ||--o{ assessment_template_versions : "template_id"
  assessment_template_versions ||--o{ assessment_criteria : "template_version_id"
  evaluation_participants ||--o{ assessments : "participant_id"
  assessment_template_versions |o--o{ assessments : "template_version_id"
  users |o--o{ assessments : "reviewer_id"
  assessments ||--o{ assessment_answers : "assessment_id"
  assessments |o--o{ assessment_answers : "assessment_id_template_version_id"
  assessment_criteria |o--o{ assessment_answers : "criterion_id_template_version_id"
  evaluation_participants ||--o{ performance_results : "participant_id"
  users |o--o{ performance_results : "recorded_by"
  scoring_rules ||--o{ scoring_rule_versions : "rule_id"
  scoring_rule_versions ||--o{ rating_bands : "rule_version_id"
  evaluation_participants ||--o{ evaluation_results : "participant_id"
  scoring_rule_versions |o--o{ evaluation_results : "rule_version_id"
  knowledge_results |o--o{ evaluation_results : "knowledge_result_id"
  assessments |o--o{ evaluation_results : "assessment_id"
  performance_results |o--o{ evaluation_results : "performance_result_id"
  evaluation_participants ||--o| published_result_pointers : "participant_id"
  evaluation_results ||--o{ published_result_pointers : "result_id_participant_id"
  workflow_templates ||--o{ workflow_versions : "template_id"
  workflow_versions ||--o{ workflow_instances : "workflow_version_id"
  evaluation_cycles |o--o{ workflow_instances : "cycle_id"
  workflow_instances ||--o{ workflow_actions : "instance_id"
  users ||--o{ workflow_actions : "actor_id"
```

## Passport + Notification + Support
```mermaid
erDiagram
  employee_groups {
    bigint id PK

  }
  employees {
    bigint id PK

  }
  users {
    bigint id PK

  }
  passport_periods {
    bigint id PK

  }
  passport_tasks {
    bigint id PK

  }
  passport_task_versions {
    bigint id PK
    bigint task_id FK
    bigint assigned_admin_id FK
  }
  passport_period_tasks {
    bigint id PK
    bigint period_id FK
    bigint task_version_id FK
  }
  passport_task_groups {
    bigint id PK
    bigint task_version_id FK
    bigint group_id FK
  }
  passport_submissions {
    bigint id PK
    bigint employee_id FK
    bigint period_task_id FK
  }
  passport_feedback {
    bigint id PK
    bigint submission_id FK
    bigint author_id FK
  }
  passport_submission_files {
    bigint id PK
    bigint submission_id FK
    bigint file_id FK
  }
  notification_templates {
    bigint id PK

  }
  notifications {
    bigint id PK
    bigint user_id FK
    bigint template_id FK
  }
  notification_deliveries {
    bigint id PK
    bigint notification_id FK
  }
  support_feedback {
    bigint id PK
    bigint employee_id FK
    bigint group_id FK
  }
  help_articles {
    bigint id PK
    bigint video_file_id FK
  }
  help_article_groups {
    bigint id PK
    bigint article_id FK
    bigint group_id FK
  }
  stored_files {
    bigint id PK

  }
  passport_tasks ||--o{ passport_task_versions : "task_id"
  users |o--o{ passport_task_versions : "assigned_admin_id"
  passport_periods ||--o{ passport_period_tasks : "period_id"
  passport_task_versions ||--o{ passport_period_tasks : "task_version_id"
  passport_task_versions ||--o{ passport_task_groups : "task_version_id"
  employee_groups ||--o{ passport_task_groups : "group_id"
  employees ||--o{ passport_submissions : "employee_id"
  passport_period_tasks ||--o{ passport_submissions : "period_task_id"
  passport_submissions ||--o{ passport_feedback : "submission_id"
  users |o--o{ passport_feedback : "author_id"
  passport_submissions ||--o{ passport_submission_files : "submission_id"
  stored_files ||--o{ passport_submission_files : "file_id"
  users ||--o{ notifications : "user_id"
  notification_templates |o--o{ notifications : "template_id"
  notifications ||--o{ notification_deliveries : "notification_id"
  employees |o--o{ support_feedback : "employee_id"
  employee_groups |o--o{ support_feedback : "group_id"
  stored_files |o--o{ help_articles : "video_file_id"
  help_articles ||--o{ help_article_groups : "article_id"
  employee_groups ||--o{ help_article_groups : "group_id"
```

## Reporting + Platform + Migration
```mermaid
erDiagram
  users {
    bigint id PK

  }
  evaluation_cycles {
    bigint id PK

  }
  report_projections {
    bigint id PK
    bigint cycle_id FK
  }
  report_exports {
    bigint id PK
    bigint requested_by FK
    bigint cycle_id FK
    bigint file_id FK
  }
  stored_files {
    bigint id PK
    bigint uploaded_by FK
  }
  audit_logs {
    bigint id PK

  }
  outbox_events {
    bigint id PK

  }
  processed_events {
    bigint id PK

  }
  idempotency_keys {
    bigint id PK
    bigint actor_id FK
  }
  import_batches {
    bigint id PK
    bigint requested_by FK
    bigint file_id FK
  }
  import_row_errors {
    bigint id PK
    bigint batch_id FK
  }
  migration_runs {
    bigint id PK

  }
  legacy_id_maps {
    bigint id PK
    bigint run_id FK
  }
  migration_exceptions {
    bigint id PK
    bigint run_id FK
  }
  legacy_archives {
    bigint id PK
    bigint run_id FK
  }
  evaluation_cycles |o--o{ report_projections : "cycle_id"
  users ||--o{ report_exports : "requested_by"
  evaluation_cycles |o--o{ report_exports : "cycle_id"
  stored_files |o--o{ report_exports : "file_id"
  users |o--o{ stored_files : "uploaded_by"
  users ||--o{ idempotency_keys : "actor_id"
  users ||--o{ import_batches : "requested_by"
  stored_files ||--o{ import_batches : "file_id"
  import_batches ||--o{ import_row_errors : "batch_id"
  migration_runs ||--o{ legacy_id_maps : "run_id"
  migration_runs ||--o{ migration_exceptions : "run_id"
  migration_runs ||--o{ legacy_archives : "run_id"
```
