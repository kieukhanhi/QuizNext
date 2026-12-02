# Data Dictionary — candidate MySQL 8.4 schema
Chỉ thiết kế, không DDL hoặc migration thực thi. {"tables":69,"columns":637,"foreignKeys":100,"uniqueKeys":75,"explicitIndexes":66,"checks":86,"applicationChecks":6}. PK id BIGINT UNSIGNED AUTO_INCREMENT; tất cả timestamps UTC; cột NULL được chỉ rõ. Không default ngầm; application ghi các giá trị state, timestamps, counters. BOOLEAN alias TINYINT(1), enforce 0/1 ở application và migration CHECK. Collation utf8mb4_0900_ai_ci cho text; mã định danh/code và key sử dụng normalization được duyệt + binary/case-sensitive collation để tránh collapse; password/token digest binary comparison. DECIMAL(18,6) lưu điểm, không FLOAT, quy tắc làm tròn 11. Các cột JSON có versioned validator (xem DATA_INTEGRITY.md). Ràng buộc FK mặc định RESTRICT, không cascade xóa lịch sử. Mỗi FK có index leading nếu chưa có; index liệt kê dưới đây là explicit, chưa gồm PK/unique/FK supporting. Framework tables riêng (xem DATABASE_DESIGN.md).

## Organization / org_units
Cây đơn vị.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| parent_id | BIGINT UNSIGNED | NULL | root null |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: parent_id, state
- FK: parent_id → org_units(id)
- CHECK: state IN ('active','inactive')
- Application invariant (not SQL CHECK): parent_id IS NULL OR parent_id <> id

## Organization / positions
Chức danh độc lập với quyền.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('active','inactive')

## Organization / employee_groups
Nhóm legacy và phân loại đối tượng.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| level | INT UNSIGNED | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('active','inactive')

## Organization / employees
Hồ sơ; dữ liệu cá nhân restricted scope.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| full_name | VARCHAR(255) | NOT NULL |  |
| org_unit_id | BIGINT UNSIGNED | NULL |  |
| position_id | BIGINT UNSIGNED | NULL |  |
| group_id | BIGINT UNSIGNED | NULL |  |
| location | VARCHAR(255) | NULL |  |
| email | VARCHAR(254) | NULL |  |
| phone | VARCHAR(32) | NULL |  |
| identity_document | VARBINARY(1024) | NULL | encrypted if approved |
| address | TEXT | NULL |  |
| employment_status | VARCHAR(64) | NOT NULL | normalized approved mapping |
| started_on | DATE | NULL |  |
| ended_on | DATE | NULL |  |
| notes | TEXT | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: org_unit_id, employment_status; group_id, employment_status; position_id; full_name
- FK: org_unit_id → org_units(id); position_id → positions(id); group_id → employee_groups(id)
- CHECK: ended_on IS NULL OR started_on IS NULL OR ended_on >= started_on

## Organization / employee_manager_links
Quan hệ quản lý có hiệu lực theo thời gian.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| employee_id | BIGINT UNSIGNED | NOT NULL |  |
| manager_id | BIGINT UNSIGNED | NOT NULL |  |
| relation_type | VARCHAR(64) | NOT NULL |  |
| valid_from | DATETIME(6) | NOT NULL |  |
| valid_until | DATETIME(6) | NULL |  |
| source_quality | VARCHAR(64) | NOT NULL | verified or legacy_current |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: employee_id, relation_type, valid_from
- Index: manager_id, relation_type, valid_until; employee_id, valid_until
- FK: employee_id → employees(id); manager_id → employees(id)
- CHECK: valid_until IS NULL OR valid_until > valid_from
- Application invariant (not SQL CHECK): employee_id <> manager_id

## Identity / users
Tài khoản, credentials mới hoặc reset pending.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| employee_id | BIGINT UNSIGNED | NULL |  |
| login | VARCHAR(100) | NOT NULL |  |
| email | VARCHAR(254) | NULL |  |
| email_verified_at | DATETIME(6) | NULL |  |
| password | VARCHAR(255) | NULL | modern hash only |
| state | VARCHAR(64) | NOT NULL |  |
| password_reset_required | BOOLEAN | NOT NULL |  |
| auth_version | INT UNSIGNED | NOT NULL |  |
| last_login_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: employee_id; login
- Index: state; email
- FK: employee_id → employees(id)
- CHECK: state IN ('pending','active','disabled'); auth_version >= 1

## Identity / roles
Vai trò.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(64) | NOT NULL |  |
| name | VARCHAR(160) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('active','inactive')

## Identity / permissions
Quyền action.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(120) | NOT NULL |  |
| description | VARCHAR(255) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: —

## Identity / role_permissions
Quyền được cấp theo role.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| role_id | BIGINT UNSIGNED | NOT NULL |  |
| permission_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: role_id, permission_id
- Index: permission_id
- FK: role_id → roles(id); permission_id → permissions(id)
- CHECK: —

## Identity / user_role_grants
Grant theo scope; lịch sử revoke.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| user_id | BIGINT UNSIGNED | NOT NULL |  |
| role_id | BIGINT UNSIGNED | NOT NULL |  |
| scope_type | VARCHAR(64) | NOT NULL |  |
| org_unit_id | BIGINT UNSIGNED | NULL |  |
| scope_key | VARCHAR(100) | NOT NULL | canonical nonnull scope identity |
| granted_by | BIGINT UNSIGNED | NULL |  |
| valid_from | DATETIME(6) | NOT NULL |  |
| valid_until | DATETIME(6) | NULL |  |
| revoked_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: user_id, role_id, scope_key, valid_from
- Index: user_id, revoked_at, valid_until; role_id; org_unit_id
- FK: user_id → users(id); role_id → roles(id); org_unit_id → org_units(id); granted_by → users(id)
- CHECK: scope_type IN ('self','assigned','supervised','organization'); valid_until IS NULL OR valid_until > valid_from

## Evaluation / evaluation_cycles
Kỳ đánh giá và lock.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| starts_at | DATETIME(6) | NULL |  |
| ends_at | DATETIME(6) | NULL |  |
| locked_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: state, starts_at
- FK: —
- CHECK: state IN ('draft','scheduled','active','reviewing','completed','archived'); ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at

## Evaluation / cycle_versions
Cấu hình kỳ đóng băng.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| cycle_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| config | JSON | NOT NULL | approved component/eligibility/time policy schema |
| state | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: cycle_id, revision; id, cycle_id
- Index: —
- FK: cycle_id → evaluation_cycles(id)
- CHECK: revision >= 1; state IN ('draft','published','retired')

## Evaluation / evaluation_participants
Một employee/kỳ; snapshot scope và eligibility.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| cycle_id | BIGINT UNSIGNED | NOT NULL |  |
| cycle_version_id | BIGINT UNSIGNED | NOT NULL |  |
| employee_id | BIGINT UNSIGNED | NOT NULL |  |
| group_id | BIGINT UNSIGNED | NULL |  |
| scope_snapshot | JSON | NOT NULL |  |
| eligibility_state | VARCHAR(64) | NOT NULL |  |
| eligibility_reason | VARCHAR(255) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: cycle_id, employee_id; id, cycle_id
- Index: employee_id, cycle_id; cycle_id, group_id, eligibility_state
- FK: cycle_id → evaluation_cycles(id); cycle_version_id,cycle_id → cycle_versions(id,cycle_id); employee_id → employees(id); group_id → employee_groups(id)
- CHECK: eligibility_state IN ('pending','eligible','exempt','ineligible','unknown')

## QuestionBank / question_categories
Danh mục.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('active','inactive')

## QuestionBank / questions
Danh tính câu hỏi.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('draft','active','retired')

## QuestionBank / question_versions
Phiên bản nội dung; key đáp án nội bộ.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| question_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| category_id | BIGINT UNSIGNED | NOT NULL |  |
| group_id | BIGINT UNSIGNED | NULL |  |
| difficulty | VARCHAR(64) | NOT NULL |  |
| question_type | VARCHAR(64) | NOT NULL |  |
| prompt | MEDIUMTEXT | NOT NULL |  |
| explanation | MEDIUMTEXT | NULL |  |
| prompt_file_id | BIGINT UNSIGNED | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: question_id, revision
- Index: category_id, difficulty, state; group_id
- FK: question_id → questions(id); category_id → question_categories(id); group_id → employee_groups(id); prompt_file_id → stored_files(id)
- CHECK: revision >= 1; question_type = 'single_choice'; state IN ('draft','published','retired')

## QuestionBank / question_options
Lựa chọn versioned.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| question_version_id | BIGINT UNSIGNED | NOT NULL |  |
| ordinal | INT UNSIGNED | NOT NULL |  |
| label | MEDIUMTEXT | NOT NULL |  |
| is_correct | BOOLEAN | NOT NULL |  |
| file_id | BIGINT UNSIGNED | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: question_version_id, ordinal
- Index: —
- FK: question_version_id → question_versions(id); file_id → stored_files(id)
- CHECK: ordinal >= 1

## Quiz / exams
Đề thuộc kỳ.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| cycle_id | BIGINT UNSIGNED | NOT NULL |  |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| description | MEDIUMTEXT | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: cycle_id, code; id, cycle_id
- Index: cycle_id, state
- FK: cycle_id → evaluation_cycles(id)
- CHECK: state IN ('draft','published','retired')

## Quiz / exam_versions
Blueprint version.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| exam_id | BIGINT UNSIGNED | NOT NULL |  |
| cycle_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| duration_seconds | INT UNSIGNED | NOT NULL |  |
| opens_at | DATETIME(6) | NULL |  |
| closes_at | DATETIME(6) | NULL |  |
| policy | JSON | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: exam_id, revision; id, cycle_id
- Index: cycle_id, state, opens_at
- FK: exam_id,cycle_id → exams(id,cycle_id)
- CHECK: revision >= 1; duration_seconds > 0; closes_at IS NULL OR opens_at IS NULL OR closes_at > opens_at; state IN ('draft','published','retired')

## Quiz / exam_version_groups
Đối tượng đề theo nhóm.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| exam_version_id | BIGINT UNSIGNED | NOT NULL |  |
| group_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: exam_version_id, group_id
- Index: group_id
- FK: exam_version_id → exam_versions(id); group_id → employee_groups(id)
- CHECK: —

## Quiz / exam_rules
Số câu theo chủ đề/độ khó.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| exam_version_id | BIGINT UNSIGNED | NOT NULL |  |
| category_id | BIGINT UNSIGNED | NOT NULL |  |
| difficulty | VARCHAR(64) | NOT NULL |  |
| question_count | INT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: exam_version_id, category_id, difficulty
- Index: —
- FK: exam_version_id → exam_versions(id); category_id → question_categories(id)
- CHECK: question_count > 0

## Quiz / exam_attempts
Lượt thi; legacy thiếu exam version thì chỉ import archive.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| participant_id | BIGINT UNSIGNED | NOT NULL |  |
| cycle_id | BIGINT UNSIGNED | NOT NULL |  |
| exam_version_id | BIGINT UNSIGNED | NULL |  |
| attempt_no | INT UNSIGNED | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| origin | VARCHAR(64) | NOT NULL |  |
| started_at | DATETIME(6) | NULL |  |
| deadline_at | DATETIME(6) | NULL |  |
| finalized_at | DATETIME(6) | NULL |  |
| last_saved_at | DATETIME(6) | NULL |  |
| lock_version | INT UNSIGNED | NOT NULL |  |
| legacy_resolution | VARCHAR(64) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: participant_id, attempt_no; id, participant_id; id, cycle_id
- Index: state, deadline_at; participant_id, state; cycle_id, state
- FK: participant_id,cycle_id → evaluation_participants(id,cycle_id); exam_version_id,cycle_id → exam_versions(id,cycle_id)
- CHECK: attempt_no >= 1; lock_version >= 1; state IN ('in_progress','submitted','expired','graded','published','legacy_archived'); origin IN ('native','legacy'); deadline_at IS NULL OR started_at IS NULL OR deadline_at >= started_at; state <> 'legacy_archived' OR origin = 'legacy'
- Application invariant (not SQL CHECK): origin = 'legacy' OR (exam_version_id IS NOT NULL AND started_at IS NOT NULL AND deadline_at IS NOT NULL)

## Quiz / attempt_questions
Snapshot câu hỏi độc lập với bank.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| attempt_id | BIGINT UNSIGNED | NOT NULL |  |
| question_version_id | BIGINT UNSIGNED | NULL |  |
| ordinal | INT UNSIGNED | NOT NULL |  |
| prompt | MEDIUMTEXT | NOT NULL |  |
| category_label | VARCHAR(255) | NULL |  |
| difficulty | VARCHAR(64) | NULL |  |
| question_type | VARCHAR(64) | NOT NULL |  |
| prompt_file_id | BIGINT UNSIGNED | NULL |  |
| max_points | DECIMAL(18,6) | NOT NULL |  |
| snapshot_quality | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: attempt_id, ordinal; id, attempt_id
- Index: —
- FK: attempt_id → exam_attempts(id); question_version_id → question_versions(id); prompt_file_id → stored_files(id)
- CHECK: ordinal >= 1; max_points >= 0

## Quiz / attempt_options
Snapshot lựa chọn, key không xuất API.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| attempt_question_id | BIGINT UNSIGNED | NOT NULL |  |
| ordinal | INT UNSIGNED | NOT NULL |  |
| label | MEDIUMTEXT | NOT NULL |  |
| is_correct | BOOLEAN | NULL | unknown legacy only |
| file_id | BIGINT UNSIGNED | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: attempt_question_id, ordinal; id, attempt_question_id
- Index: —
- FK: attempt_question_id → attempt_questions(id); file_id → stored_files(id)
- CHECK: ordinal >= 1

## Quiz / attempt_answers
Một đáp án single choice hiện hành; khóa khi finalized.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| attempt_id | BIGINT UNSIGNED | NOT NULL |  |
| attempt_question_id | BIGINT UNSIGNED | NOT NULL |  |
| selected_option_id | BIGINT UNSIGNED | NULL |  |
| saved_at | DATETIME(6) | NULL |  |
| answer_version | INT UNSIGNED | NOT NULL |  |
| awarded_points | DECIMAL(18,6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: attempt_question_id
- Index: attempt_id
- FK: attempt_question_id,attempt_id → attempt_questions(id,attempt_id); selected_option_id,attempt_question_id → attempt_options(id,attempt_question_id)
- CHECK: answer_version >= 1; awarded_points IS NULL OR awarded_points >= 0

## Quiz / knowledge_results
Kết quả kiến thức đóng băng theo lượt.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| attempt_id | BIGINT UNSIGNED | NOT NULL |  |
| question_count | INT UNSIGNED | NULL |  |
| correct_count | INT UNSIGNED | NULL |  |
| raw_score | DECIMAL(18,6) | NULL |  |
| max_score | DECIMAL(18,6) | NULL |  |
| percentage | DECIMAL(18,6) | NULL |  |
| grading_version | VARCHAR(100) | NULL |  |
| computed_at | DATETIME(6) | NULL |  |
| origin | VARCHAR(64) | NOT NULL |  |
| quality | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: attempt_id
- Index: —
- FK: attempt_id → exam_attempts(id)
- CHECK: correct_count IS NULL OR question_count IS NULL OR correct_count <= question_count; max_score IS NULL OR max_score >= 0; origin IN ('native','legacy')

## Quiz / retake_grants
Quyền thi lại, không xóa attempt cũ.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| participant_id | BIGINT UNSIGNED | NOT NULL |  |
| prior_attempt_id | BIGINT UNSIGNED | NULL |  |
| granted_by | BIGINT UNSIGNED | NOT NULL |  |
| reason | TEXT | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| expires_at | DATETIME(6) | NULL |  |
| consumed_attempt_id | BIGINT UNSIGNED | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: consumed_attempt_id
- Index: participant_id, state
- FK: participant_id → evaluation_participants(id); prior_attempt_id,participant_id → exam_attempts(id,participant_id); consumed_attempt_id,participant_id → exam_attempts(id,participant_id); granted_by → users(id)
- CHECK: state IN ('granted','consumed','revoked','expired')

## Assessment / assessment_templates
Bộ tiêu chí.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('draft','active','retired')

## Assessment / assessment_template_versions
Bộ tiêu chí phiên bản.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| template_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: template_id, revision
- Index: —
- FK: template_id → assessment_templates(id)
- CHECK: revision >= 1; state IN ('draft','published','retired')

## Assessment / assessment_criteria
Tiêu chí và thang điểm đã version.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| template_version_id | BIGINT UNSIGNED | NOT NULL |  |
| ordinal | INT UNSIGNED | NOT NULL |  |
| prompt | TEXT | NOT NULL |  |
| scale | JSON | NOT NULL | allowed values and labels |
| weight | DECIMAL(18,6) | NULL |  |
| max_points | DECIMAL(18,6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: template_version_id, ordinal; id, template_version_id
- Index: —
- FK: template_version_id → assessment_template_versions(id)
- CHECK: ordinal >= 1; max_points IS NULL OR max_points >= 0; weight IS NULL OR weight >= 0

## Assessment / assessments
Một dòng revision của đánh giá; historical unmapped archive.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| participant_id | BIGINT UNSIGNED | NOT NULL |  |
| template_version_id | BIGINT UNSIGNED | NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| reviewer_id | BIGINT UNSIGNED | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| score | DECIMAL(18,6) | NULL |  |
| submitted_at | DATETIME(6) | NULL |  |
| decided_at | DATETIME(6) | NULL |  |
| reviewer_comment | MEDIUMTEXT | NULL |  |
| approver_comment | MEDIUMTEXT | NULL |  |
| rejection_reason | TEXT | NULL |  |
| origin | VARCHAR(64) | NOT NULL |  |
| lock_version | INT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: participant_id, revision; id, template_version_id
- Index: participant_id, state; reviewer_id, state
- FK: participant_id → evaluation_participants(id); template_version_id → assessment_template_versions(id); reviewer_id → users(id)
- CHECK: revision >= 1; lock_version >= 1; origin IN ('native','legacy'); state IN ('draft','submitted','approved','rejected','legacy_archived')
- Application invariant (not SQL CHECK): origin = 'legacy' OR template_version_id IS NOT NULL

## Assessment / assessment_answers
Chi tiết tiêu chí và snapshot cho lịch sử.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| assessment_id | BIGINT UNSIGNED | NOT NULL |  |
| template_version_id | BIGINT UNSIGNED | NULL |  |
| criterion_id | BIGINT UNSIGNED | NULL |  |
| ordinal | INT UNSIGNED | NOT NULL |  |
| prompt_snapshot | TEXT | NOT NULL |  |
| points | DECIMAL(18,6) | NULL |  |
| comment | TEXT | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: assessment_id, ordinal
- Index: —
- FK: assessment_id → assessments(id); assessment_id,template_version_id → assessments(id,template_version_id); criterion_id,template_version_id → assessment_criteria(id,template_version_id)
- CHECK: ordinal >= 1
- Application invariant (not SQL CHECK): criterion_id IS NULL OR template_version_id IS NOT NULL

## Performance / performance_results
Revision điểm kinh doanh.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| participant_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| score | DECIMAL(18,6) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| source_kind | VARCHAR(64) | NOT NULL |  |
| recorded_by | BIGINT UNSIGNED | NULL |  |
| recorded_at | DATETIME(6) | NULL |  |
| reason | TEXT | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: participant_id, revision
- Index: participant_id, state
- FK: participant_id → evaluation_participants(id); recorded_by → users(id)
- CHECK: revision >= 1; state IN ('draft','approved','superseded','legacy_archived')

## Scoring / scoring_rules
Danh tính quy tắc.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('draft','active','retired')

## Scoring / scoring_rule_versions
Cấu hình công thức allowlisted; không arbitrary code.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| rule_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| formula_kind | VARCHAR(64) | NOT NULL |  |
| config | JSON | NOT NULL |  |
| rounding_policy | JSON | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: rule_id, revision
- Index: —
- FK: rule_id → scoring_rules(id)
- CHECK: revision >= 1; state IN ('draft','published','retired')

## Scoring / rating_bands
Ngưỡng phân loại versioned.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| rule_version_id | BIGINT UNSIGNED | NOT NULL |  |
| ordinal | INT UNSIGNED | NOT NULL |  |
| rating_code | VARCHAR(64) | NOT NULL |  |
| label | VARCHAR(160) | NOT NULL |  |
| lower_bound | DECIMAL(18,6) | NULL |  |
| upper_bound | DECIMAL(18,6) | NULL |  |
| lower_inclusive | BOOLEAN | NOT NULL |  |
| upper_inclusive | BOOLEAN | NOT NULL |  |
| condition_config | JSON | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: rule_version_id, ordinal
- Index: —
- FK: rule_version_id → scoring_rule_versions(id)
- CHECK: ordinal >= 1; upper_bound IS NULL OR lower_bound IS NULL OR upper_bound >= lower_bound

## Scoring / evaluation_results
Kết quả tổng hợp versioned, canonical published pointer.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| participant_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| rule_version_id | BIGINT UNSIGNED | NULL |  |
| knowledge_result_id | BIGINT UNSIGNED | NULL |  |
| assessment_id | BIGINT UNSIGNED | NULL |  |
| performance_result_id | BIGINT UNSIGNED | NULL |  |
| input_snapshot | JSON | NOT NULL |  |
| intermediate_values | JSON | NULL |  |
| final_score | DECIMAL(18,6) | NULL |  |
| rating_code | VARCHAR(64) | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| origin | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| lock_version | INT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: participant_id, revision; id, participant_id
- Index: participant_id, state; published_at
- FK: participant_id → evaluation_participants(id); rule_version_id → scoring_rule_versions(id); knowledge_result_id → knowledge_results(id); assessment_id → assessments(id); performance_result_id → performance_results(id)
- CHECK: revision >= 1; lock_version >= 1; origin IN ('native','legacy'); state IN ('incomplete','draft','approved','published','superseded','legacy_archived')
- Application invariant (not SQL CHECK): origin = 'legacy' OR rule_version_id IS NOT NULL

## Scoring / published_result_pointers
Một revision công bố hiện hành/participant.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| participant_id | BIGINT UNSIGNED | NOT NULL |  |
| result_id | BIGINT UNSIGNED | NOT NULL |  |
| published_at | DATETIME(6) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: participant_id; result_id
- Index: —
- FK: participant_id → evaluation_participants(id); result_id,participant_id → evaluation_results(id,participant_id)
- CHECK: —

## Workflow / workflow_templates
Định nghĩa luồng.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('draft','active','retired')

## Workflow / workflow_versions
Luồng phê duyệt đóng băng.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| template_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| definition | JSON | NOT NULL | ordered steps/permission and scope |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: template_id, revision
- Index: —
- FK: template_id → workflow_templates(id)
- CHECK: revision >= 1; state IN ('draft','published','retired')

## Workflow / workflow_instances
Luồng đang chạy; polymorphic owner enforced by contract.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| workflow_version_id | BIGINT UNSIGNED | NOT NULL |  |
| resource_type | VARCHAR(64) | NOT NULL |  |
| resource_id | BIGINT UNSIGNED | NOT NULL |  |
| resource_revision | INT UNSIGNED | NOT NULL |  |
| cycle_id | BIGINT UNSIGNED | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| current_step | INT UNSIGNED | NULL |  |
| lock_version | INT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: resource_type, resource_id, resource_revision
- Index: state, current_step; cycle_id
- FK: workflow_version_id → workflow_versions(id); cycle_id → evaluation_cycles(id)
- CHECK: lock_version >= 1; state IN ('pending','approved','rejected','cancelled')

## Workflow / workflow_actions
Nhật ký quyết định append-only.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| instance_id | BIGINT UNSIGNED | NOT NULL |  |
| sequence_no | INT UNSIGNED | NOT NULL |  |
| step_no | INT UNSIGNED | NOT NULL |  |
| actor_id | BIGINT UNSIGNED | NOT NULL |  |
| decision | VARCHAR(64) | NOT NULL |  |
| reason | TEXT | NULL |  |
| acted_at | DATETIME(6) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: instance_id, sequence_no
- Index: —
- FK: instance_id → workflow_instances(id); actor_id → users(id)
- CHECK: sequence_no >= 1

## Passport / passport_periods
Năm/đợt độc lập.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| year | SMALLINT UNSIGNED | NOT NULL |  |
| period_no | INT UNSIGNED | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| starts_at | DATETIME(6) | NULL |  |
| ends_at | DATETIME(6) | NULL |  |
| completion_policy | JSON | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: year, period_no
- Index: state, starts_at
- FK: —
- CHECK: period_no >= 1; ends_at IS NULL OR starts_at IS NULL OR ends_at > starts_at; state IN ('draft','active','closed','archived')

## Passport / passport_tasks
Danh tính nhiệm vụ.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code
- Index: —
- FK: —
- CHECK: state IN ('draft','active','retired')

## Passport / passport_task_versions
Nội dung/version và điều kiện phản hồi.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| task_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| name | VARCHAR(255) | NOT NULL |  |
| description | MEDIUMTEXT | NULL |  |
| note | TEXT | NULL |  |
| feedback_required | BOOLEAN | NULL |  |
| assigned_admin_id | BIGINT UNSIGNED | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: task_id, revision
- Index: —
- FK: task_id → passport_tasks(id); assigned_admin_id → users(id)
- CHECK: revision >= 1; state IN ('draft','published','retired')

## Passport / passport_period_tasks
Gán phiên bản nhiệm vụ cho đợt.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| period_id | BIGINT UNSIGNED | NOT NULL |  |
| task_version_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: period_id, task_version_id
- Index: task_version_id
- FK: period_id → passport_periods(id); task_version_id → passport_task_versions(id)
- CHECK: —

## Passport / passport_task_groups
Đối tượng nhóm theo version.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| task_version_id | BIGINT UNSIGNED | NOT NULL |  |
| group_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: task_version_id, group_id
- Index: group_id
- FK: task_version_id → passport_task_versions(id); group_id → employee_groups(id)
- CHECK: —

## Passport / passport_submissions
Revision hoạt động theo employee/đợt/task.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| employee_id | BIGINT UNSIGNED | NOT NULL |  |
| period_task_id | BIGINT UNSIGNED | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| task_name | VARCHAR(255) | NOT NULL |  |
| comment | MEDIUMTEXT | NULL |  |
| completed_on | DATE | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| submitted_at | DATETIME(6) | NULL |  |
| origin | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: employee_id, period_task_id, revision
- Index: period_task_id, state; employee_id, state
- FK: employee_id → employees(id); period_task_id → passport_period_tasks(id)
- CHECK: revision >= 1; state IN ('draft','submitted','confirmed','rejected','legacy_archived'); origin IN ('native','legacy')

## Passport / passport_feedback
Phản hồi theo submission.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| submission_id | BIGINT UNSIGNED | NOT NULL |  |
| author_id | BIGINT UNSIGNED | NULL |  |
| body | TEXT | NOT NULL |  |
| posted_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: submission_id, posted_at
- FK: submission_id → passport_submissions(id); author_id → users(id)
- CHECK: —

## Passport / passport_submission_files
Minh chứng private.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| submission_id | BIGINT UNSIGNED | NOT NULL |  |
| file_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: submission_id, file_id
- Index: —
- FK: submission_id → passport_submissions(id); file_id → stored_files(id)
- CHECK: —

## Notification / notification_templates
Mẫu có revision.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| code | VARCHAR(100) | NOT NULL |  |
| revision | INT UNSIGNED | NOT NULL |  |
| subject | VARCHAR(255) | NOT NULL |  |
| body | MEDIUMTEXT | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: code, revision
- Index: —
- FK: —
- CHECK: revision >= 1; state IN ('draft','active','retired')

## Notification / notifications
Inbox, nội dung tối thiểu.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| user_id | BIGINT UNSIGNED | NOT NULL |  |
| template_id | BIGINT UNSIGNED | NULL |  |
| event_key | VARCHAR(180) | NOT NULL |  |
| payload | JSON | NOT NULL |  |
| read_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: user_id, event_key
- Index: user_id, read_at, created_at
- FK: user_id → users(id); template_id → notification_templates(id)
- CHECK: —

## Notification / notification_deliveries
Delivery status per channel.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| notification_id | BIGINT UNSIGNED | NOT NULL |  |
| channel | VARCHAR(64) | NOT NULL |  |
| dedupe_key | VARCHAR(180) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| attempt_count | INT UNSIGNED | NOT NULL |  |
| sent_at | DATETIME(6) | NULL |  |
| provider_ref | VARCHAR(255) | NULL |  |
| last_error_code | VARCHAR(64) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: dedupe_key
- Index: state, created_at; notification_id
- FK: notification_id → notifications(id)
- CHECK: state IN ('queued','sending','sent','failed','unknown')

## Support / support_feedback
Phản hồi legacy có thể chưa khớp employee.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| employee_id | BIGINT UNSIGNED | NULL |  |
| group_id | BIGINT UNSIGNED | NULL |  |
| sender_snapshot | JSON | NULL | restricted legacy contact |
| body | TEXT | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| submitted_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: state, submitted_at; employee_id
- FK: employee_id → employees(id); group_id → employee_groups(id)
- CHECK: —

## Support / help_articles
Nội dung trợ giúp; không auto map article legacy.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| title | VARCHAR(255) | NOT NULL |  |
| body | MEDIUMTEXT | NULL |  |
| video_file_id | BIGINT UNSIGNED | NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| published_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: state, published_at
- FK: video_file_id → stored_files(id)
- CHECK: state IN ('draft','published','archived')

## Support / help_article_groups
Đối tượng trợ giúp.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| article_id | BIGINT UNSIGNED | NOT NULL |  |
| group_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: article_id, group_id
- Index: group_id
- FK: article_id → help_articles(id); group_id → employee_groups(id)
- CHECK: —

## Reporting / report_projections
Read model rebuildable; scope at query.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| projection_type | VARCHAR(64) | NOT NULL |  |
| resource_key | VARCHAR(160) | NOT NULL |  |
| cycle_id | BIGINT UNSIGNED | NULL |  |
| source_revision | INT UNSIGNED | NOT NULL |  |
| payload | JSON | NOT NULL |  |
| projected_at | DATETIME(6) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: projection_type, resource_key
- Index: projection_type, cycle_id, projected_at
- FK: cycle_id → evaluation_cycles(id)
- CHECK: —

## Reporting / report_exports
Export filters, revision/as-of and private artifact.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| requested_by | BIGINT UNSIGNED | NOT NULL |  |
| cycle_id | BIGINT UNSIGNED | NULL |  |
| report_type | VARCHAR(64) | NOT NULL |  |
| filters | JSON | NOT NULL |  |
| snapshot_ref | JSON | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| file_id | BIGINT UNSIGNED | NULL |  |
| expires_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: requested_by, state; state, expires_at
- FK: requested_by → users(id); cycle_id → evaluation_cycles(id); file_id → stored_files(id)
- CHECK: state IN ('queued','running','ready','failed','expired')

## Platform / stored_files
Private storage metadata; no public path.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| storage_key | VARCHAR(255) | NOT NULL |  |
| original_name | VARCHAR(255) | NOT NULL |  |
| mime_type | VARCHAR(120) | NOT NULL |  |
| byte_size | BIGINT UNSIGNED | NOT NULL |  |
| sha256 | CHAR(64) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| uploaded_by | BIGINT UNSIGNED | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: storage_key
- Index: state, created_at; sha256
- FK: uploaded_by → users(id)
- CHECK: state IN ('quarantined','ready','rejected','deleted')

## Platform / audit_logs
Append-only audit; actor IDs may be service or deleted historical reference.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| event_uuid | CHAR(36) | NOT NULL |  |
| occurred_at | DATETIME(6) | NOT NULL |  |
| actor_id | BIGINT UNSIGNED | NULL |  |
| actor_kind | VARCHAR(64) | NOT NULL |  |
| action | VARCHAR(120) | NOT NULL |  |
| resource_type | VARCHAR(64) | NOT NULL |  |
| resource_id | VARCHAR(100) | NULL |  |
| cycle_id | BIGINT UNSIGNED | NULL |  |
| outcome | VARCHAR(64) | NOT NULL |  |
| reason_code | VARCHAR(64) | NULL |  |
| correlation_id | CHAR(36) | NOT NULL |  |
| metadata | JSON | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: event_uuid
- Index: actor_id, occurred_at; resource_type, resource_id, occurred_at; correlation_id; cycle_id, occurred_at
- FK: —
- CHECK: —

## Platform / outbox_events
Critical events persisted with owner mutation.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| event_uuid | CHAR(36) | NOT NULL |  |
| event_type | VARCHAR(120) | NOT NULL |  |
| schema_version | INT UNSIGNED | NOT NULL |  |
| aggregate_type | VARCHAR(64) | NOT NULL |  |
| aggregate_id | VARCHAR(100) | NOT NULL |  |
| aggregate_revision | INT UNSIGNED | NULL |  |
| payload | JSON | NOT NULL |  |
| occurred_at | DATETIME(6) | NOT NULL |  |
| available_at | DATETIME(6) | NOT NULL |  |
| lease_until | DATETIME(6) | NULL |  |
| lease_token | CHAR(36) | NULL |  |
| published_at | DATETIME(6) | NULL |  |
| attempt_count | INT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: event_uuid
- Index: published_at, available_at, lease_until; aggregate_type, aggregate_id
- FK: —
- CHECK: schema_version >= 1

## Platform / processed_events
Consumer dedupe transaction.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| event_uuid | CHAR(36) | NOT NULL |  |
| handler | VARCHAR(120) | NOT NULL |  |
| processed_at | DATETIME(6) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: event_uuid, handler
- Index: —
- FK: —
- CHECK: —

## Platform / idempotency_keys
Scoped request receipt.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| actor_id | BIGINT UNSIGNED | NOT NULL |  |
| action | VARCHAR(120) | NOT NULL |  |
| resource_key | VARCHAR(120) | NOT NULL |  |
| request_key | VARCHAR(128) | NOT NULL |  |
| request_hash | CHAR(64) | NOT NULL |  |
| response_status | SMALLINT UNSIGNED | NULL |  |
| receipt | JSON | NULL | allowlisted no secrets |
| expires_at | DATETIME(6) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: actor_id, action, resource_key, request_key
- Index: expires_at
- FK: actor_id → users(id)
- CHECK: —

## Platform / import_batches
Generic import job tracking, owner handles writes.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| owner_module | VARCHAR(64) | NOT NULL |  |
| requested_by | BIGINT UNSIGNED | NOT NULL |  |
| file_id | BIGINT UNSIGNED | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| stats | JSON | NULL |  |
| confirmed_at | DATETIME(6) | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: owner_module, state; requested_by
- FK: requested_by → users(id); file_id → stored_files(id)
- CHECK: —

## Platform / import_row_errors
Sanitized row error, no raw PII.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| batch_id | BIGINT UNSIGNED | NOT NULL |  |
| row_no | INT UNSIGNED | NOT NULL |  |
| error_code | VARCHAR(64) | NOT NULL |  |
| field_name | VARCHAR(100) | NULL |  |
| message | VARCHAR(255) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: batch_id, row_no
- FK: batch_id → import_batches(id)
- CHECK: —

## Migration / migration_runs
Controlled ETL manifest, no actual ETL yet.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| source_system | VARCHAR(64) | NOT NULL |  |
| snapshot_digest | CHAR(64) | NOT NULL |  |
| mapping_version | VARCHAR(64) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| started_at | DATETIME(6) | NULL |  |
| finished_at | DATETIME(6) | NULL |  |
| stats | JSON | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: source_system, snapshot_digest, mapping_version
- Index: state
- FK: —
- CHECK: —

## Migration / legacy_id_maps
Crosswalk source table/key to target entity, one-to-many via target slot.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| source_system | VARCHAR(64) | NOT NULL |  |
| source_table | VARCHAR(64) | NOT NULL |  |
| source_key | VARCHAR(180) | NOT NULL |  |
| target_table | VARCHAR(64) | NOT NULL |  |
| target_slot | VARCHAR(100) | NOT NULL |  |
| target_id | BIGINT UNSIGNED | NOT NULL |  |
| source_digest | CHAR(64) | NOT NULL |  |
| run_id | BIGINT UNSIGNED | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: source_system, source_table, source_key, target_table, target_slot
- Index: target_table, target_id; run_id
- FK: run_id → migration_runs(id)
- CHECK: —

## Migration / migration_exceptions
Quarantine ledger; raw evidence stored separately protected.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| run_id | BIGINT UNSIGNED | NOT NULL |  |
| source_table | VARCHAR(64) | NOT NULL |  |
| source_key | VARCHAR(180) | NOT NULL |  |
| field_name | VARCHAR(100) | NULL |  |
| error_code | VARCHAR(64) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| protected_ref | VARCHAR(255) | NULL |  |
| resolution | TEXT | NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: —
- Index: run_id, state; source_table, source_key
- FK: run_id → migration_runs(id)
- CHECK: —

## Migration / legacy_archives
Restricted reference for unresolved/retained original metadata; no password.
| Cột | Kiểu | Nullability | Ý nghĩa/default |
|---|---|---|---|
| id | BIGINT UNSIGNED | NOT NULL | AUTO_INCREMENT; PK |
| run_id | BIGINT UNSIGNED | NOT NULL |  |
| source_table | VARCHAR(64) | NOT NULL |  |
| source_key | VARCHAR(180) | NOT NULL |  |
| source_digest | CHAR(64) | NOT NULL |  |
| protected_ref | VARCHAR(255) | NOT NULL |  |
| reason_code | VARCHAR(64) | NOT NULL |  |
| state | VARCHAR(64) | NOT NULL |  |
| created_at | DATETIME(6) | NOT NULL | UTC; application writes |
| updated_at | DATETIME(6) | NOT NULL | UTC; application writes (append-only rows keep original value) |

- Unique: run_id, source_table, source_key
- Index: —
- FK: run_id → migration_runs(id)
- CHECK: —
