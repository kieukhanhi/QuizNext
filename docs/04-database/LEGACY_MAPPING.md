# Legacy field mapping — 17 source tables
Baseline 6e6f240, source prefix eapp_. All 17 tables and listed fields included; source values not copied into Git. "archive" = protected encrypted snapshot/reference, not public Git; "quarantine" = exception and no invented relationship. Every imported entity writes legacy_id_maps with source table/key, target slot, digest; one-to-many children use deterministic ordinal/slot. Existing target rows are not overwritten if digest differs. Nullable target only when unknown is supported. Password explicitly excluded from archive payloads and operational import (source backup protected separately).
| Source table | Target(s) | Rule |
|---|---|---|
| users_group | employee_groups | 1:1 normalized group |
| users | employees, users, positions, org_units, employee_manager_links | staged identity and relationship pass |
| evaluations | evaluation_cycles, cycle_versions, evaluation_participants | version draft/archived; participants derived only from evidence |
| quiz_category | question_categories | 1:1 |
| quiz_bank | questions, question_versions, question_options, stored_files | parse and validate 4 options, version |
| quiz_exam | exams, exam_versions, exam_version_groups, exam_rules | CSV/JSON normalized |
| quiz_result | exam_attempts, attempt_questions, attempt_options, attempt_answers, knowledge_results | legacy archived if ambiguous |
| quiz_result_log | same as quiz_result | retain distinct attempts/log provenance; dedupe only confirmed same copy |
| attitude_criterias | assessment_templates, assessment_template_versions, assessment_criteria | import observed criteria, no assume historical version |
| attitude_results | assessments, assessment_answers | historical revision, status/provenance |
| sale_performances | performance_results | code/eid participant; revisions |
| passport_quizz | passport_tasks, passport_task_versions, passport_task_groups | group JSON parse |
| passport_result | passport_periods, passport_period_tasks, passport_submissions | year/time pair, version evidence |
| passport_feedback | passport_feedback | linked submission/author |
| users_feedback | support_feedback | nullable unmatched sender |
| help | help_articles, help_article_groups, stored_files | media validation |
| article | legacy_archives | Q09 unresolved; no automatic publication/deletion |
## Field-level mapping (source → target / transformation)
### 01 users_group
- gid → crosswalk key; group_name → employee_groups.name; code → code normalized; level → level nullable; status → state via approved code map.
### 02 users
- id → crosswalk employees/users; gid → employees.group_id; code → employees.code and users.login (collision review); name → full_name; title → positions.code (derive dictionary, not role grants); location → employees.location, org_unit_id only if verified classification.
- password → EXCLUDE operational import; users.password=NULL, reset_required=true, state pending until approved provisioning; no plaintext/hash in logs; email_verified_at unknown.
- starting_day/stopping_day → started_on/ended_on after date parse; update_date → archive provenance (not new updated_at if invalid); passport → identity_document encrypted only if required and approved, otherwise protected archive; address/phone/email → employee fields with validation; users.email only if verified association, no automatic verification; status → employment_status mapping and account state policy separately; note → employees.notes restricted.
- code_team_leader/code_sales_sup/code_rsm → employee_manager_links by exact unique code with relation types, source_quality=legacy_current; unknown validity not reconstructed (valid_from = approved import effective time, not historical fact). Missing/ambiguous/self/cycle -> exception.
- scores → archive historical summary only (not authoritative score); done/attit/replay/caching → archive original flags, never set global new workflow state or infer completion; send_email/mail_hs/received → protected communication provenance, no automatic email send or notification delivery fabricated.
### 03 evaluations
- eid → crosswalk cycle; evaluation_name → name; generate stable code LEGACY-EVAL-{eid}; status → reviewed lifecycle, not automatically activate; cycle_versions.config minimal provenance and missing flags; dates not in source -> NULL. participants derive unique cycle+employee from result/assessment/performance evidence, exam eligibility only after approved rules; no fabricated participation.
### 04 quiz_category
- cid → crosswalk; category_name → name; generate code LEGACY-CAT-{cid}; status → state.
### 05 quiz_bank
- id → crosswalk question/version; question → prompt; q_value → option rows via parsed ordered JSON; answers → is_correct using validated source option key; description → explanation; level → difficulty code reviewed; quiz_cid → category_id; ugid → group_id only if valid mapping, else exception/NULL for known absent; question_images → prompt_file_id; qvalue_1/2/3/4 → corresponding option file_id, path validated/hashed; status → state/version state. Missing/wrong keys or duplicate ordinals quarantine; no auto publish invalid bank.
### 06 quiz_exam
- id → exams/version crosswalk; quizze_name → name; description → description; eid → cycle_id; gid → exam_version_groups from comma-separated IDs, dedupe only exact repeated association; quizze_cate → exam_rules(category from chude, difficulty from level, question_count from question), validate parse and positive integer; quizze_time minutes → duration_seconds * 60, range check; start_day/end_day → opens_at/closes_at using confirmed timezone, preserve literal midnight, no extend end date; status → state; generate exam code from source id. Invalid groups/rules/time quarantine; no implicit publication.
### 07 quiz_result and 08 quiz_result_log (shared field mapping; all source columns)
- id → crosswalk using source table + id, distinguish result/log; uid → participant employee, eid → cycle, gid → historical scope group evidence. exam_version_id only if unique defensible mapping from evidence (cycle/group/config/date); no direct exam_id in legacy, otherwise NULL with legacy_archived. Do not infer bank version from matching text alone.
- question → attempt_questions.prompt/ordinal; q_value → attempt_options.label/ordinal; right_answer → is_correct on snapshot, unknown/null if missing; answers → selected_option_id by corresponding source option key, unanswered stays NULL; description → protected snapshot archive (not publicly accessible); level/quiz_cid → per-question difficulty/category label where positional alignment proven, else original protected; images → snapshot file refs only when exact validated link, otherwise missing evidence.
- starting_time → started_at; ending_time → provenance of legacy end (do not assume finalization vs planned deadline; set deadline/finalized only with semantics evidence); last_response_time → last_saved_at; score → knowledge_results.raw_score; percentage → percentage decimal preserving original value; count correct/question_count only when parse proven, max_score/grading_version unknown unless confirmed. No recompute/overwrite original. Snapshot max_points default 1 only if verified by legacy config for record; otherwise archive unresolved rows pending review.
- browser/ip_address/error/error_note/status/replay → restricted provenance; derive archive quality/state only after review, not native active. replay not sufficient unique attempt number; deterministic sort by verified timestamp, source table/key tiebreaker, label chronological uncertainty. quiz_result_log.add_date → archive provenance (not actual exam time). Both rows retained even if duplicates until evidence verifies copy; if exact duplicate approved, two crosswalk records to same target with reason. No fabricated retake grant/approver.
### 09 attitude_criterias
- id → criterion crosswalk; question → prompt; q_value → scale JSON from actual values; status → approved state/template membership; ordinal from verified source order. One imported template version only for observed current definition; cannot assert used in prior cycles. Missing historical max_points/weight stay NULL.
### 10 attitude_results
- id → assessment crosswalk; uid/eval_id → participant; code_team_leader/code_sales_sup/code_rsm → protected reviewer/scope provenance (not automatic reviewer identity); a_value → assessment_answers ordinal/prompt_snapshot/points/comment; criterion_id and template_version_id only when exact version evidence, otherwise NULL; score → original assessment score; rated_day → submitted_at only if verified semantics; rsm_comment/ss_comment → approver_comment/reviewer_comment with original JSON protected; confirm_day → decided_at if confirmed semantics; status → reviewed normalized state; why_rejected → rejection_reason. Do not invent workflow actions or actor; archive if ambiguous. Multiple rows -> deterministic revisions with exception if chronology unclear.
### 11 sale_performances
- id → crosswalk performance; code → unique employee code; eid → cycle; score → decimal, no clamp; add_date → recorded_at if valid; source_kind=legacy; state legacy_archived unless business approval evidence; actor unknown NULL. Duplicates code+eid preserved as revisions, no choose latest without rule.
### 12 passport_quizz
- id → task/version crosswalk; name → task + version name; description → version.description; note → note; gid → passport_task_groups via JSON parse; feedback → feedback_required only if code semantics confirmed; admin_id → assigned_admin_id via user crosswalk; status → reviewed state. Version is observed definition, not assert historical task content.
### 13 passport_result
- id → submission crosswalk; uid → employee; pid → task/version; taskname → task_name snapshot; comment → comment; datecomplete → completed_on; time/year → period_no/year (time 1/2 observed; unknown -> exception); created/modify → timestamp provenance, submitted_at only when semantics verified; status → reviewed state. Derive period/period_task from evidence, unknown dates/policy NULL; use historical task version only when proven; else create explicitly identified legacy snapshot version from available evidence, do not attach current version as historical fact. Preserve all revisions, no implicit confirm or >=4 recomputation.
### 14 passport_feedback
- id → crosswalk; rid → submission by exact source result key; uid → verify employee ownership matches submission, else exception; feedback → body; admin_id → author user only if resolved, else NULL + provenance; created → posted_at via date parser.
### 15 users_feedback
- id → crosswalk; fullname/code/phone/email → restricted sender_snapshot, code resolves employee only if unique; gid → group_id; note → body; add_date → submitted_at; status → reviewed support state. Do not create employee for unmatched feedback.
### 16 help
- id → help article crosswalk; title → title; note → body (sanitize HTML, retain original in approved archive); video → validated private stored_files; add_date → provenance, published_at only if known; gid → help_article_groups. No public access or publication inferred.
### 17 article
- id,cate_id,title,alias,description,date_note,date_edit,uid,public → retain protected archive and manifest; no verified category model or active use; source no declared PK found, use stable row digest + occurrence index within frozen snapshot to distinguish duplicates, no assumed unique id. Q09 owner approves map to Support or retain archive; do not auto publish.
## users_view (not counted as table)
Model references users_view; not present in extracted dump. Request production DDL/view definition from authorized owner at 14, not access now. Reconstruct read model only after verified semantics; no additional legacy table asserted.
## Reconciliation
Per table source row count = migrated + approved duplicate alias + archived + quarantined (mutually exclusive disposition). Child option/answer rows tracked separately; crosswalk counts may exceed source rows. Hash canonical source row without password, source snapshot checksum separately protected; validate source data types, IDs, FK, chronology and aggregate score precision. All unresolved exceptions require explicit owner disposition, no silent skip.
