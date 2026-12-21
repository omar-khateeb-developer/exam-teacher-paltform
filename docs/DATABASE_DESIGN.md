# DATABASE DESIGN (MySQL 8.0+ — Shared Database, Shared Schema)

> **Design Principles (Part 22):** Strict referential integrity (`InnoDB`, `utf8mb4_unicode_ci`), composite tenant indexes leading with `organization_id`, explicit foreign keys (no weak large polymorphic relations), immutable historical snapshots for exams/answers/events/mastery, and explicit soft-delete vs. append-only lifecycles.

---

## 1. Conceptual Entity-Relationship Diagram (ERD)

```mermaid
erDiagram
    users ||--o{ organization_memberships : "has memberships"
    organizations ||--o{ organization_branches : "has branches"
    organizations ||--o{ organization_memberships : "has members"
    roles ||--o{ organization_memberships : "assigned role"
    users ||--o| student_profiles : "global student identity"
    users ||--o| teacher_profiles : "teacher profile"
    users ||--o{ parent_student_links : "guardian link"
    organizations ||--o{ classes : "owns"
    classes ||--o{ class_enrollments : "enrolls"
    student_profiles ||--o{ class_enrollments : "enrolled in"

    organizations ||--o{ subjects : "owns"
    educational_levels ||--o{ grades : "contains"
    organizations ||--o{ learning_objectives : "defines"
    organizations ||--o{ educational_sources : "owns"
    educational_sources ||--o{ source_documents : "stores files"
    source_documents ||--o{ document_chunks : "extracted chunks"

    organizations ||--o{ question_banks : "owns"
    question_banks ||--o{ questions : "contains"
    questions ||--o{ question_versions : "immutable versions"
    question_versions ||--o{ question_source_refs : "traceable to"
    question_versions }o--o{ learning_objectives : "assesses"

    organizations ||--o{ examinations : "owns"
    examinations ||--o{ exam_snapshots : "published snapshot"
    examinations ||--o{ exam_attempts : "taken via"
    exam_snapshots ||--o{ exam_attempts : "freezes structure"
    exam_attempts ||--o{ attempt_answers : "captures responses"
    attempt_answers ||--o{ attempt_answer_revisions : "immutable revisions"
    exam_attempts ||--o{ attempt_events : "idempotent events"
    exam_attempts ||--o{ adaptive_decisions : "selection log"
    attempt_answers ||--o| grading_results : "evaluation"
    grading_results ||--o{ detected_errors : "evidence tags"

    student_profiles ||--o{ skill_observations : "evidence history"
    skill_observations }o--|| learning_objectives : "measures"
    student_profiles ||--o{ mastery_snapshots : "timeline"
    student_profiles ||--o{ remedial_assignments : "assigned"

    organizations ||--o{ organization_subscriptions : "subscribes"
    subscription_plans ||--o{ organization_subscriptions : "plan"
    organizations ||--o{ ai_usage_logs : "governed AI"
    organizations ||--o{ audit_logs : "immutable audit"
```

---

## 2. Global Conventions Across All Tables

- **Primary Keys:** `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY` (except high-volume event logs where `id` + `uuid`/`idempotency_key` are indexed).
- **Timestamps:** `created_at TIMESTAMP NULL`, `updated_at TIMESTAMP NULL`.
- **Soft Deletes (`deleted_at TIMESTAMP NULL`):** Used ONLY on recoverable catalog/entity tables (`organizations`, `classes`, `subjects`, `educational_sources`, `questions`, `examinations`). **Never** soft-delete immutable audit, event, revision, grading, or snapshot records.
- **Tenant Ownership:**
  - `GLOBAL`: Platform-wide or cross-org identity (`users`, `student_profiles`, `roles`, `permissions`, `educational_levels`, `grades`, `subscription_plans`).
  - `TENANT`: Carries `organization_id BIGINT UNSIGNED NOT NULL` FK → `organizations(id)` with leading index `(organization_id, ...)`.
  - `HYBRID` (`organization_id NULLABLE`): System-provided global defaults + org-customizable items (`subjects`, `learning_objectives`, `error_rules`, `remedial_templates`).

---

## 3. Core Tables by Domain

### 3.1 Identity, Tenancy, People & Academics (Modules 1–5)

| Table | Owner | Lifecycle | Key Columns (Types, Nullability, Defaults) | PK / FK / Unique / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `users` | GLOBAL | SoftDelete | `id`, `name VARCHAR(150)`, `email VARCHAR(191) NULL`, `phone VARCHAR(30) NULL`, `password VARCHAR(255)`, `preferred_locale VARCHAR(10) DEFAULT 'ar'`, `preferred_theme VARCHAR(10) DEFAULT 'light'`, `is_super_admin BOOLEAN DEFAULT 0`, `status VARCHAR(20) DEFAULT 'active'`, `last_login_at TIMESTAMP NULL` | PK(`id`); UK(`email`), UK(`phone`); IDX(`status`) |
| `organizations` | TENANT-ROOT | SoftDelete | `id`, `name VARCHAR(200)`, `slug VARCHAR(120)`, `type VARCHAR(30)` (`school\|center\|academy\|independent`), `country_code CHAR(2) NULL`, `default_locale VARCHAR(10) DEFAULT 'ar'`, `timezone VARCHAR(64) DEFAULT 'UTC'`, `status VARCHAR(20) DEFAULT 'active'`, `settings_json JSON NULL` | PK(`id`); UK(`slug`); IDX(`status`) |
| `organization_branches` | TENANT | SoftDelete | `id`, `organization_id`, `name VARCHAR(150)`, `code VARCHAR(50) NULL`, `is_main BOOLEAN DEFAULT 0`, `status VARCHAR(20) DEFAULT 'active'` | PK(`id`); FK(`organization_id`→`organizations`); UK(`organization_id`,`code`); IDX(`organization_id`,`status`) |
| `roles` | GLOBAL/HYBRID | Active | `id`, `organization_id NULL`, `code VARCHAR(60)`, `name_ar VARCHAR(100)`, `name_en VARCHAR(100)`, `is_system BOOLEAN DEFAULT 0` | PK(`id`); FK(`organization_id`); UK(`organization_id`,`code`) |
| `permissions` | GLOBAL | Active | `id`, `module VARCHAR(60)`, `code VARCHAR(100)`, `description VARCHAR(255) NULL` | PK(`id`); UK(`code`); IDX(`module`) |
| `role_permissions` | GLOBAL | Active | `role_id`, `permission_id` | PK(`role_id`,`permission_id`); FK(`role_id`), FK(`permission_id`) |
| `organization_memberships` | TENANT | Active | `id`, `organization_id`, `branch_id NULL`, `user_id`, `role_id`, `status VARCHAR(20) DEFAULT 'active'` (`invited\|active\|suspended`), `joined_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`branch_id`), FK(`user_id`), FK(`role_id`); UK(`organization_id`,`user_id`,`branch_id`); IDX(`user_id`,`status`) |
| `student_profiles` | GLOBAL | SoftDelete | `id`, `user_id`, `global_student_code VARCHAR(40)`, `birth_year SMALLINT UNSIGNED NULL`, `is_minor BOOLEAN DEFAULT 1`, `guardian_consent_status VARCHAR(20) DEFAULT 'pending'` | PK(`id`); FK(`user_id`→`users`); UK(`user_id`), UK(`global_student_code`) |
| `teacher_profiles` | GLOBAL | SoftDelete | `id`, `user_id`, `is_independent BOOLEAN DEFAULT 0`, `specialization VARCHAR(150) NULL`, `bio TEXT NULL` | PK(`id`); FK(`user_id`→`users`); UK(`user_id`) |
| `parent_student_links` | GLOBAL | Active | `id`, `parent_user_id`, `student_profile_id`, `relationship VARCHAR(30)`, `verified_at TIMESTAMP NULL` | PK(`id`); FK(`parent_user_id`→`users`), FK(`student_profile_id`); UK(`parent_user_id`,`student_profile_id`) |
| `classes` | TENANT | SoftDelete | `id`, `organization_id`, `branch_id NULL`, `grade_id NULL`, `academic_year VARCHAR(20)`, `name VARCHAR(150)`, `code VARCHAR(50) NULL`, `status VARCHAR(20) DEFAULT 'active'` | PK(`id`); FK(`organization_id`), FK(`branch_id`), FK(`grade_id`); IDX(`organization_id`,`academic_year`,`status`) |
| `class_teachers` | TENANT | Active | `id`, `organization_id`, `class_id`, `teacher_profile_id`, `subject_id NULL`, `is_primary BOOLEAN DEFAULT 1` | PK(`id`); FK(`organization_id`), FK(`class_id`), FK(`teacher_profile_id`), FK(`subject_id`); UK(`class_id`,`teacher_profile_id`,`subject_id`) |
| `class_enrollments` | TENANT | Active | `id`, `organization_id`, `class_id`, `student_profile_id`, `status VARCHAR(20) DEFAULT 'active'` (`active\|completed\|withdrawn`), `enrolled_at TIMESTAMP`, `ended_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`class_id`), FK(`student_profile_id`); UK(`class_id`,`student_profile_id`); IDX(`organization_id`,`student_profile_id`,`status`) |

### 3.2 Taxonomy, Subjects, Sources & Content (Modules 6–11)

| Table | Owner | Lifecycle | Key Columns | PK / FK / Unique / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `educational_levels` | GLOBAL | Active | `id`, `code VARCHAR(50)`, `name_ar VARCHAR(100)`, `name_en VARCHAR(100)`, `sort_order SMALLINT` | PK(`id`); UK(`code`) |
| `grades` | GLOBAL | Active | `id`, `educational_level_id`, `code VARCHAR(50)`, `name_ar VARCHAR(100)`, `name_en VARCHAR(100)`, `sort_order SMALLINT` | PK(`id`); FK(`educational_level_id`); UK(`code`) |
| `subjects` | HYBRID | SoftDelete | `id`, `organization_id NULL`, `code VARCHAR(60)`, `name_ar VARCHAR(120)`, `name_en VARCHAR(120)`, `default_content_language VARCHAR(10) DEFAULT 'en'` | PK(`id`); FK(`organization_id`); UK(`organization_id`,`code`) |
| `topics` | HYBRID | SoftDelete | `id`, `organization_id NULL`, `subject_id`, `parent_topic_id NULL`, `educational_level_id NULL`, `grade_id NULL`, `title VARCHAR(200)`, `language VARCHAR(10)` | PK(`id`); FK(`organization_id`), FK(`subject_id`), FK(`parent_topic_id`→`topics`), FK(`educational_level_id`), FK(`grade_id`); IDX(`organization_id`,`subject_id`) |
| `learning_objectives` | HYBRID | Active | `id`, `organization_id NULL`, `subject_id`, `topic_id NULL`, `educational_level_id NULL`, `grade_id NULL`, `code VARCHAR(80)`, `title VARCHAR(200)`, `description TEXT NULL`, `language VARCHAR(10)` | PK(`id`); FK(`organization_id`), FK(`subject_id`), FK(`topic_id`); UK(`organization_id`,`code`) |
| `educational_sources` | TENANT | SoftDelete | `id`, `organization_id`, `owner_user_id`, `subject_id`, `educational_level_id NULL`, `grade_id NULL`, `topic_id NULL`, `language VARCHAR(10)`, `source_type VARCHAR(20)` (`pdf\|docx\|txt\|manual\|url`), `title VARCHAR(255)`, `external_url VARCHAR(500) NULL`, `processing_status VARCHAR(25) DEFAULT 'pending'` (`pending\|processing\|completed\|failed\|reviewed`) | PK(`id`); FK(`organization_id`), FK(`owner_user_id`→`users`), FK(`subject_id`), FK(`topic_id`); IDX(`organization_id`,`processing_status`) |
| `source_documents` | TENANT | Immutable | `id`, `organization_id`, `source_id`, `storage_disk VARCHAR(30)`, `storage_path VARCHAR(500)`, `original_filename VARCHAR(255) NULL`, `mime_type VARCHAR(100) NULL`, `file_size_bytes BIGINT UNSIGNED`, `sha256_hash CHAR(64)`, `page_count INT UNSIGNED NULL` | PK(`id`); FK(`organization_id`), FK(`source_id`→`educational_sources`); IDX(`organization_id`,`sha256_hash`) |
| `document_chunks` | TENANT | Active | `id`, `organization_id`, `source_document_id`, `chunk_index INT UNSIGNED`, `page_number INT UNSIGNED NULL`, `section_heading VARCHAR(255) NULL`, `content_text MEDIUMTEXT`, `token_estimate INT UNSIGNED`, `extracted_concepts_json JSON NULL`, `teacher_verified BOOLEAN DEFAULT 0` | PK(`id`); FK(`organization_id`), FK(`source_document_id`); UK(`source_document_id`,`chunk_index`); IDX(`organization_id`,`page_number`) |
| `content_items` | TENANT | SoftDelete | `id`, `organization_id`, `topic_id`, `learning_objective_id NULL`, `item_type VARCHAR(30)` (`lesson\|grammar_rule\|vocabulary\|explanation\|example\|exercise`), `title VARCHAR(255)`, `body MEDIUMTEXT`, `metadata_json JSON NULL`, `source_chunk_id NULL` | PK(`id`); FK(`organization_id`), FK(`topic_id`), FK(`learning_objective_id`), FK(`source_chunk_id`→`document_chunks`); IDX(`organization_id`,`item_type`) |

### 3.3 Question Bank & Versioning (Modules 12–13)

| Table | Owner | Lifecycle | Key Columns | PK / FK / Unique / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `question_banks` | TENANT | SoftDelete | `id`, `organization_id`, `owner_user_id`, `subject_id`, `title VARCHAR(200)`, `visibility VARCHAR(20) DEFAULT 'organization'` (`private\|organization\|shared`) | PK(`id`); FK(`organization_id`), FK(`owner_user_id`), FK(`subject_id`); IDX(`organization_id`,`subject_id`) |
| `questions` | TENANT | SoftDelete | `id`, `organization_id`, `question_bank_id`, `question_type VARCHAR(30)` (`mcq\|true_false\|fill_blank\|sentence_correction\|matching\|ordering\|short_answer\|long_answer\|essay\|listening\|speaking\|image_based`), `subject_id`, `topic_id NULL`, `educational_level_id NULL`, `grade_id NULL`, `language VARCHAR(10)`, `creation_method VARCHAR(25)` (`manual\|local_algo\|ai_assisted`), `review_status VARCHAR(25) DEFAULT 'draft'` (`draft\|under_review\|approved\|published\|archived`), `current_version_id BIGINT UNSIGNED NULL`, `created_by_user_id` | PK(`id`); FK(`organization_id`), FK(`question_bank_id`), FK(`subject_id`), FK(`created_by_user_id`); IDX(`organization_id`,`review_status`,`question_type`) |
| `question_versions` | TENANT | Immutable | `id`, `organization_id`, `question_id`, `version_number INT UNSIGNED`, `difficulty_level DECIMAL(4,2)` (`1.00..5.00`), `max_score DECIMAL(6,2) DEFAULT 1.00`, `prompt_json JSON`, `options_json JSON NULL`, `answer_key_json JSON`, `grading_rules_json JSON`, `explanation_json JSON NULL`, `incorrect_explanations_json JSON NULL`, `media_paths_json JSON NULL`, `tags_json JSON NULL`, `created_by_user_id`, `approved_by_user_id NULL`, `approved_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`question_id`), FK(`created_by_user_id`), FK(`approved_by_user_id`); UK(`question_id`,`version_number`) |
| `question_objective_links` | TENANT | Active | `question_version_id`, `learning_objective_id`, `organization_id`, `weight DECIMAL(4,2) DEFAULT 1.00` | PK(`question_version_id`,`learning_objective_id`); FK(`question_version_id`), FK(`learning_objective_id`), FK(`organization_id`) |
| `question_source_refs` | TENANT | Immutable | `id`, `organization_id`, `question_version_id`, `source_id`, `source_document_id NULL`, `page_number INT UNSIGNED NULL`, `section_label VARCHAR(255) NULL`, `excerpt TEXT NULL`, `learning_objective_id NULL` | PK(`id`); FK(`organization_id`), FK(`question_version_id`), FK(`source_id`), FK(`source_document_id`), FK(`learning_objective_id`) |
| `question_approval_logs` | TENANT | Immutable | `id`, `organization_id`, `question_id`, `question_version_id`, `from_status VARCHAR(25)`, `to_status VARCHAR(25)`, `actor_user_id`, `notes TEXT NULL`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`question_id`), FK(`question_version_id`), FK(`actor_user_id`) |

### 3.4 Examinations, Snapshots, Delivery, Activity Tracking & Adaptive (Modules 14–16, 20)

| Table | Owner | Lifecycle | Key Columns | PK / FK / Unique / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `examinations` | TENANT | SoftDelete | `id`, `organization_id`, `class_id NULL`, `subject_id`, `created_by_user_id`, `title VARCHAR(255)`, `mode VARCHAR(20)` (`traditional\|adaptive`), `status VARCHAR(20) DEFAULT 'draft'` (`draft\|published\|closed\|archived`), `duration_minutes INT UNSIGNED NULL`, `starts_at TIMESTAMP NULL`, `ends_at TIMESTAMP NULL`, `max_attempts TINYINT UNSIGNED DEFAULT 1`, `allow_offline BOOLEAN DEFAULT 0`, `settings_json JSON`, `adaptive_config_json JSON NULL`, `published_snapshot_id BIGINT UNSIGNED NULL` | PK(`id`); FK(`organization_id`), FK(`class_id`), FK(`subject_id`), FK(`created_by_user_id`); IDX(`organization_id`,`status`,`starts_at`) |
| `exam_snapshots` | TENANT | Immutable | `id`, `organization_id`, `examination_id`, `snapshot_version INT UNSIGNED`, `config_json JSON`, `questions_payload_json MEDIUMTEXT`, `total_max_score DECIMAL(8,2)`, `created_by_user_id`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`examination_id`); UK(`examination_id`,`snapshot_version`) |
| `exam_attempts` | TENANT | Immutable | `id`, `organization_id`, `examination_id`, `exam_snapshot_id`, `student_profile_id`, `attempt_number TINYINT UNSIGNED`, `status VARCHAR(25) DEFAULT 'in_progress'` (`in_progress\|paused\|submitted\|expired\|graded`), `started_at TIMESTAMP`, `submitted_at TIMESTAMP NULL`, `expires_at TIMESTAMP NULL`, `active_time_seconds INT UNSIGNED DEFAULT 0`, `elapsed_seconds INT UNSIGNED DEFAULT 0`, `total_score DECIMAL(8,2) NULL`, `max_score DECIMAL(8,2)`, `is_offline_synced BOOLEAN DEFAULT 0`, `current_question_id BIGINT UNSIGNED NULL` | PK(`id`); FK(`organization_id`), FK(`examination_id`), FK(`exam_snapshot_id`), FK(`student_profile_id`); UK(`examination_id`,`student_profile_id`,`attempt_number`); IDX(`organization_id`,`examination_id`,`status`) |
| `attempt_answers` | TENANT | Active/Frozen | `id`, `organization_id`, `exam_attempt_id`, `question_id`, `question_version_id`, `display_order INT UNSIGNED`, `raw_answer_json JSON NULL`, `normalized_answer_json JSON NULL`, `is_flagged BOOLEAN DEFAULT 0`, `revision_count INT UNSIGNED DEFAULT 0`, `first_viewed_at TIMESTAMP NULL`, `first_answered_at TIMESTAMP NULL`, `last_answered_at TIMESTAMP NULL`, `active_time_seconds INT UNSIGNED DEFAULT 0`, `revisit_count INT UNSIGNED DEFAULT 0` | PK(`id`); FK(`organization_id`), FK(`exam_attempt_id`), FK(`question_id`), FK(`question_version_id`); UK(`exam_attempt_id`,`question_version_id`) |
| `attempt_answer_revisions` | TENANT | Immutable | `id`, `organization_id`, `attempt_answer_id`, `exam_attempt_id`, `revision_sequence INT UNSIGNED`, `previous_answer_json JSON NULL`, `new_answer_json JSON NULL`, `attempt_event_id BIGINT UNSIGNED NULL`, `created_at TIMESTAMP(3)` | PK(`id`); FK(`organization_id`), FK(`attempt_answer_id`), FK(`exam_attempt_id`); UK(`attempt_answer_id`,`revision_sequence`) |
| `attempt_events` | TENANT | Immutable | `id`, `organization_id`, `exam_attempt_id`, `student_profile_id`, `question_id NULL`, `event_type VARCHAR(40)`, `server_sequence INT UNSIGNED`, `server_timestamp TIMESTAMP(3)`, `client_timestamp TIMESTAMP(3) NULL`, `idempotency_key CHAR(36)`, `session_token_hash CHAR(64) NULL`, `payload_json JSON NULL` | PK(`id`); FK(`organization_id`), FK(`exam_attempt_id`), FK(`student_profile_id`); UK(`exam_attempt_id`,`idempotency_key`); IDX(`exam_attempt_id`,`server_sequence`) |
| `adaptive_decisions` | TENANT | Immutable | `id`, `organization_id`, `exam_attempt_id`, `step_number INT UNSIGNED`, `selected_question_version_id`, `algorithm_name VARCHAR(60)`, `reason_code VARCHAR(80)`, `input_evidence_json JSON`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`exam_attempt_id`), FK(`selected_question_version_id`); UK(`exam_attempt_id`,`step_number`) |

### 3.5 Grading, Error Detection, Mastery & Remedial (Modules 17–19, 21)

| Table | Owner | Lifecycle | Key Columns | PK / FK / Unique / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `grading_results` | TENANT | Versioned/Audit | `id`, `organization_id`, `attempt_answer_id`, `exam_attempt_id`, `auto_score DECIMAL(6,2)`, `final_score DECIMAL(6,2)`, `max_score DECIMAL(6,2)`, `correctness_status VARCHAR(20)` (`correct\|partial\|incorrect\|uncertain`), `grading_method VARCHAR(30)` (`deterministic\|local_algo\|local_model\|external_ai\|manual`), `confidence DECIMAL(5,4) NULL`, `applied_rules_json JSON NULL`, `explanation TEXT NULL`, `review_status VARCHAR(25)` (`auto_accepted\|pending_review\|teacher_confirmed\|teacher_overridden`), `reviewed_by_user_id NULL`, `reviewed_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`attempt_answer_id`), FK(`exam_attempt_id`), FK(`reviewed_by_user_id`); UK(`attempt_answer_id`); IDX(`organization_id`,`review_status`) |
| `error_rules` | HYBRID | Versioned | `id`, `organization_id NULL`, `code VARCHAR(60)`, `name VARCHAR(150)`, `description TEXT`, `grammar_topic VARCHAR(100)`, `educational_level_id NULL`, `detection_logic_json JSON`, `positive_examples_json JSON`, `negative_examples_json JSON`, `explanation TEXT`, `correct_form_template VARCHAR(255) NULL`, `rule_version INT UNSIGNED DEFAULT 1`, `min_confidence DECIMAL(4,3) DEFAULT 0.700`, `is_active BOOLEAN DEFAULT 1` | PK(`id`); FK(`organization_id`), FK(`educational_level_id`); UK(`organization_id`,`code`,`rule_version`) |
| `detected_errors` | TENANT | Immutable | `id`, `organization_id`, `grading_result_id`, `student_profile_id`, `error_rule_id NULL`, `certainty_tier VARCHAR(20)` (`confirmed\|probable\|potential\|unclassified`), `confidence DECIMAL(5,4)`, `evidence_span_json JSON`, `explanation TEXT`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`grading_result_id`), FK(`student_profile_id`), FK(`error_rule_id`); IDX(`organization_id`,`student_profile_id`,`certainty_tier`) |
| `skill_observations` | TENANT | Immutable | `id`, `organization_id`, `student_profile_id`, `learning_objective_id`, `grading_result_id`, `is_correct BOOLEAN NULL`, `score_ratio DECIMAL(5,4)`, `question_difficulty DECIMAL(4,2)`, `evidence_reliability DECIMAL(4,3)`, `observed_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`student_profile_id`), FK(`learning_objective_id`), FK(`grading_result_id`); IDX(`organization_id`,`student_profile_id`,`learning_objective_id`,`observed_at`) |
| `mastery_snapshots` | TENANT | Immutable | `id`, `organization_id`, `student_profile_id`, `learning_objective_id`, `mastery_score DECIMAL(5,4)`, `confidence DECIMAL(5,4)`, `trend_status VARCHAR(25)` (`improving\|regressing\|stable\|repeated_error\|newly_acquired\|uncertain`), `model_used VARCHAR(40)`, `evidence_count INT UNSIGNED`, `evidence_refs_json JSON`, `computed_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`student_profile_id`), FK(`learning_objective_id`); IDX(`organization_id`,`student_profile_id`,`learning_objective_id`,`computed_at`) |
| `remedial_templates` | HYBRID | Active | `id`, `organization_id NULL`, `learning_objective_id`, `error_rule_id NULL`, `difficulty_level DECIMAL(4,2)`, `template_json JSON`, `explanation_body TEXT`, `is_approved BOOLEAN DEFAULT 0` | PK(`id`); FK(`organization_id`), FK(`learning_objective_id`), FK(`error_rule_id`) |
| `remedial_assignments` | TENANT | Active | `id`, `organization_id`, `student_profile_id`, `learning_objective_id`, `remedial_template_id NULL`, `triggered_by_attempt_id NULL`, `status VARCHAR(25) DEFAULT 'assigned'` (`assigned\|in_progress\|completed\|reassessed`), `pre_mastery_score DECIMAL(5,4) NULL`, `post_mastery_score DECIMAL(5,4) NULL`, `assigned_at TIMESTAMP`, `completed_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`student_profile_id`), FK(`learning_objective_id`), FK(`triggered_by_attempt_id`); IDX(`organization_id`,`student_profile_id`,`status`) |

### 3.6 Analytics Projections, Reporting, Notifications, AI Governance, Billing & Audit (Modules 22–29)

| Table | Owner | Lifecycle | Key Columns | PK / FK / Unique / Indexes |
| :--- | :--- | :--- | :--- | :--- |
| `analytics_rollups` | TENANT | Derived Cache | `id`, `organization_id`, `scope_type VARCHAR(30)` (`student\|class\|question\|exam`), `scope_id BIGINT UNSIGNED`, `period_key VARCHAR(20)`, `metrics_json JSON`, `computed_at TIMESTAMP` | PK(`id`); FK(`organization_id`); UK(`organization_id`,`scope_type`,`scope_id`,`period_key`) |
| `report_exports` | TENANT | Immutable/TTL | `id`, `organization_id`, `requested_by_user_id`, `report_type VARCHAR(40)`, `format VARCHAR(10)` (`pdf\|xlsx\|csv`), `filters_json JSON`, `status VARCHAR(20)`, `storage_path VARCHAR(500) NULL`, `expires_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`requested_by_user_id`); IDX(`organization_id`,`status`) |
| `notifications` | TENANT | Active | `id CHAR(36) PRIMARY KEY`, `organization_id NULL`, `user_id`, `type VARCHAR(120)`, `data_json JSON`, `read_at TIMESTAMP NULL`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`user_id`); IDX(`user_id`,`organization_id`,`read_at`) |
| `ai_organization_policies` | TENANT | Active | `id`, `organization_id`, `external_ai_enabled BOOLEAN DEFAULT 0`, `local_model_enabled BOOLEAN DEFAULT 0`, `allowed_operations_json JSON`, `require_human_approval BOOLEAN DEFAULT 1`, `monthly_budget_cents INT UNSIGNED DEFAULT 0`, `updated_by_user_id` | PK(`id`); FK(`organization_id`), FK(`updated_by_user_id`); UK(`organization_id`) |
| `ai_usage_logs` | TENANT | Immutable | `id`, `organization_id`, `actor_user_id NULL`, `operation_type VARCHAR(60)`, `tier_used VARCHAR(25)` (`local_model\|external_ai`), `provider VARCHAR(50) NULL`, `model_name VARCHAR(80) NULL`, `input_tokens INT UNSIGNED DEFAULT 0`, `output_tokens INT UNSIGNED DEFAULT 0`, `cost_cents INT UNSIGNED DEFAULT 0`, `credits_deducted INT UNSIGNED DEFAULT 0`, `status VARCHAR(20)`, `pii_scrubbed BOOLEAN DEFAULT 1`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`actor_user_id`); IDX(`organization_id`,`created_at`) |
| `subscription_plans` | GLOBAL | Active | `id`, `code VARCHAR(60)`, `name_ar VARCHAR(120)`, `name_en VARCHAR(120)`, `billing_cycle VARCHAR(20)`, `trial_days SMALLINT UNSIGNED DEFAULT 14`, `grace_days SMALLINT UNSIGNED DEFAULT 7`, `storage_limit_mb INT UNSIGNED`, `included_ai_credits INT UNSIGNED DEFAULT 0`, `entitlements_json JSON`, `is_active BOOLEAN DEFAULT 1` | PK(`id`); UK(`code`) |
| `organization_subscriptions` | TENANT | Active | `id`, `organization_id`, `plan_id`, `status VARCHAR(25)` (`trial\|active\|grace\|canceled_at_period_end\|expired`), `currency CHAR(3)`, `trial_ends_at TIMESTAMP NULL`, `current_period_start TIMESTAMP`, `current_period_end TIMESTAMP`, `grace_ends_at TIMESTAMP NULL`, `cancel_at_period_end BOOLEAN DEFAULT 0`, `renewal_policy VARCHAR(25)` | PK(`id`); FK(`organization_id`), FK(`plan_id`); IDX(`organization_id`,`status`) |
| `ai_credit_grants` | TENANT | Active | `id`, `organization_id`, `source_type VARCHAR(25)` (`plan\|topup\|manual`), `credits_granted INT UNSIGNED`, `credits_remaining INT UNSIGNED`, `expires_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`); IDX(`organization_id`,`expires_at`) |
| `invoices` | TENANT | Immutable | `id`, `organization_id`, `subscription_id NULL`, `invoice_number VARCHAR(60)`, `currency CHAR(3)`, `subtotal_minor BIGINT`, `tax_rate_bp INT UNSIGNED DEFAULT 0`, `tax_minor BIGINT DEFAULT 0`, `total_minor BIGINT`, `payment_method_type VARCHAR(25)` (`manual\|gateway\|hybrid`), `status VARCHAR(25)` (`draft\|issued\|paid\|void`), `issued_at TIMESTAMP`, `paid_at TIMESTAMP NULL` | PK(`id`); FK(`organization_id`), FK(`subscription_id`); UK(`invoice_number`); IDX(`organization_id`,`status`) |
| `audit_logs` | HYBRID | Immutable | `id`, `organization_id NULL`, `actor_user_id NULL`, `action VARCHAR(100)`, `target_type VARCHAR(80)`, `target_id BIGINT UNSIGNED NULL`, `before_json JSON NULL`, `after_json JSON NULL`, `ip_address VARCHAR(45) NULL`, `user_agent VARCHAR(255) NULL`, `created_at TIMESTAMP` | PK(`id`); FK(`organization_id`), FK(`actor_user_id`); IDX(`organization_id`,`action`,`created_at`) |

---

## 4. Data Lifecycle & Retention Notes

- **Immutable Records (Append-Only):** `source_documents`, `question_versions`, `exam_snapshots`, `attempt_events`, `attempt_answer_revisions`, `adaptive_decisions`, `detected_errors`, `skill_observations`, `mastery_snapshots`, `ai_usage_logs`, `invoices`, `audit_logs`.
- **Minor Privacy & Retention:** `student_profiles` stores minimal PII (`birth_year`, not full DOB unless legally required); retention/anonymization jobs scrub `users` PII on approved deletion requests while preserving anonymized statistical integrity where permitted.
