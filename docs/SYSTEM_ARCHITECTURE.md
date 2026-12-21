# SYSTEM ARCHITECTURE

**Project:** AI-Assisted, Local-First Educational Assessment & Learning Analytics SaaS  
**Backend:** Laravel 12 (PHP 8.4+) — Modular Monolith  
**Database:** MySQL 8.0+ (Shared Database, Shared Schema)  
**Realtime / Queue:** Laravel Reverb + Redis (fallback: `database` queue locally)  
**Frontend (Proposed Default):** Inertia.js + Vue 3 + Tailwind CSS + Vite PWA (`IndexedDB` offline exam buffer) — *pending final owner sign-off*

---

## 1. Modular Monolith Structure (`app/Modules/`)

Each of the 29 required modules owns its Models, Actions/Services, Policies, FormRequests, API Resources, Events, Jobs, and internal Contracts. Cross-module calls MUST go through explicit Service/Contract interfaces or Domain Events—never direct cross-module Model queries for writes.

| # | Module Namespace | Core Responsibility | Key Inbound / Outbound Boundaries |
| :- | :--- | :--- | :--- |
| 1 | `IdentityAuth` | Users, login, sessions, API tokens, password/2FA | Emits `UserRegistered`, `SessionIssued` |
| 2 | `Organizations` | Organizations, branches, settings, tenant status | Provides `OrganizationContract` |
| 3 | `Memberships` | Org memberships, scoped roles, permissions, active org switch | Provides `TenantAccessContract` |
| 4 | `People` | Global Student identities, Teacher profiles, Parent links | Links `users` ↔ `organizations` without duplicating identity |
| 5 | `Academics` | Academic years, classes/groups, enrollments | Consumes `People`, `Subjects` |
| 6 | `Subjects` | Subjects & curriculum containers | Provides `SubjectContract` |
| 7 | `Taxonomy` | Educational levels, grades, language-independent hierarchy | Provides `TaxonomyContract` |
| 8 | `Sources` | Source uploads (PDF/DOCX/TXT/URL/text), storage metadata | Emits `SourceUploaded` |
| 9 | `DocumentProcessing` | Local text extraction, structure chunking, page indexing | Consumes `Sources`, emits `DocumentProcessed` |
| 10 | `Content` | Topics, subtopics, lessons, grammar rules, vocabulary, examples | Consumes `DocumentProcessed`, `Taxonomy` |
| 11 | `LearningObjectives` | Skill/objective catalog & prerequisite graph | Referenced by `Content`, `QuestionBank`, `Mastery` |
| 12 | `QuestionBank` | 12 question types, versioned content, lifecycle workflow | Provides immutable `QuestionVersion` snapshots |
| 13 | `QuestionGeneration` | Local rule/template candidate generation + optional AI fallback | Outputs `Draft` items into `QuestionBank` |
| 14 | `Examinations` | Traditional & adaptive exam config, schedules, versioned snapshots | Locks `ExamSnapshot` on publish |
| 15 | `ExamDelivery` | Attempt lifecycle, navigation rules, answer persistence, offline sync | Emits `AttemptStarted`, `AnswerSaved`, `AttemptSubmitted` |
| 16 | `ActivityTracking` | Idempotent event ingestion, revision history, active-time metrics | Consumes client/server events → feeds `LiveMonitoring` & `Analytics` |
| 17 | `Grading` | `GradingStrategyInterface` per type, normalization, review queue | Consumes `AttemptSubmitted`, emits `AttemptGraded` |
| 18 | `ErrorDetection` | Configurable English grammar/error rules & evidence tagging | Consumes graded text responses, feeds `Mastery` & `Remedial` |
| 19 | `Mastery` | Skill observation log, BKT/weighted mastery timeline | Consumes `AttemptGraded` & `ErrorDetected` |
| 20 | `AdaptiveTesting` | Local rule-based (and future BKT/IRT) next-question & stop engine | Consumes `ExamDelivery` + `Mastery`, logs `AdaptiveDecision` |
| 21 | `Remedial` | Template-based exercise selection, assignments, pre/post re-eval | Consumes `Mastery` + `ErrorDetection` |
| 22 | `StudentAnalytics` | Individual mastery, weak skills, time, progress trends | Read-model projections over `Mastery`, `Grading`, `ActivityTracking` |
| 23 | `ClassroomAnalytics` | Class averages, skill heatmaps, question item-analysis | Read-model projections over `Academics`, `Grading` |
| 24 | `Reporting` | Local PDF/Excel/CSV report generation & export audit | Queued jobs; tenant-scoped signed downloads |
| 25 | `Notifications` | In-app, email, push/Reverb alerts (teacher alerts, review needed) | Tenant-aware queued notifications |
| 26 | `AiGovernance` | Centralized `AiOrchestrator`, quota/budget, PII scrubber, local-first router | Sole gateway to local/external AI providers |
| 27 | `Billing` | Plans, trials, grace periods, invoices, hybrid payments, AI credits | Enforces `EntitlementGuard` across modules |
| 28 | `Audit` | Immutable administrative & grade/permission/AI/export logs | Listens to critical domain events + explicit audit calls |
| 29 | `SystemAdmin` | Super-admin tenant oversight, global flags, health & queues | Bypass tenant scope ONLY via audited `SuperAdminContext` |

---

## 2. Multi-Tenant Isolation Strategy (Shared DB + Shared Schema)

1. **Tenant Resolution Pipeline:**
   - Every authenticated tenant request resolves `TenantContext` (`organization_id`, `branch_id?`, `membership_id`, `role_id`) via HTTP middleware from `X-Organization-Id` header or active session `active_organization_id`, **verified against `organization_memberships` (`status = active`)**.
   - Client-supplied `organization_id` in request bodies is **never trusted**; controllers inject `TenantContext->organizationId()`.
2. **Database & Query Enforcement:**
   - All tenant-owned tables carry `organization_id` (`BIGINT UNSIGNED NOT NULL`) with composite indexes starting with `organization_id`.
   - `BelongsToOrganization` trait registers a strict global `TenantScope` (`where table.organization_id = TenantContext::id()`), failing closed (throwing `MissingTenantContextException`) on tenant-scoped queries when no `TenantContext` or explicit `SystemBypassContext` is active.
3. **Cross-Layer Isolation:**
   - **Jobs:** `TenantAwareJob` serializes `organization_id` and restores `TenantContext` in `handle()`.
   - **Cache:** Keys prefixed `org:{id}:...`.
   - **Storage:** Private disk path `tenants/{organization_id}/{module}/...`; downloads served only via signed/authorized controller routes.
   - **Search / Exports / Notifications / Reverb:** Channels prefixed `private-org.{organization_id}.*`; exports & queries strictly scoped by `organization_id`.
   - **Global Identity + Scoped Records:** `users` and `student_profiles` support global identity (so a student or teacher can work across multiple organizations), while `organization_memberships`, `enrollments`, `exam_attempts`, `mastery_snapshots`, and `remedial_assignments` remain strictly isolated per `organization_id`.

---

## 3. Local-First Intelligence Architecture (`AiGovernance`)

Every intelligent feature follows the mandatory 5-tier cascade inside `IntelligenceRouter`:
1. **Tier 1 — Deterministic Laravel:** Exact/normalized matching, rule tables, SQL aggregations, state machines.
2. **Tier 2 — Local Algorithmic Analysis:** Levenshtein/N-gram similarity, weighted scoring, rule-based adaptive selector, Bayesian Knowledge Tracing (BKT), statistical outlier/discrimination indices.
3. **Tier 3 — Local Open-Source Models (Optional):** Self-hosted `Ollama` / `llama.cpp` / Python internal HTTP/CLI microservice (sentence similarity, Whisper speech-to-text) — disabled unless server resources are verified and explicitly enabled.
4. **Tier 4 — External AI (Exceptional Fallback Only):** Disabled by default. Accessible **only** via `AiOrchestrator`, which enforces: global switch → org subscription entitlement → org policy → operation allowlist → monthly/credit budget → PII anonymizer (strips student names, emails, IDs) → audit log.
5. **Tier 5 — Human Teacher Review:** If confidence < threshold or AI unavailable, route safely to `needs_teacher_review` without fabricating marks or errors.

---

## 4. Grading Engine Architecture (`Grading`)

- **Contract:** `App\Modules\Grading\Contracts\GradingStrategyInterface` with `grade(AttemptAnswer $answer, QuestionVersion $question, GradingContext $ctx): GradingResult`.
- **Implementations (12 Question Types):**
  - Deterministic: `MultipleChoiceGrader`, `TrueFalseGrader`, `MatchingGrader`, `OrderingGrader`, `FillBlankGrader` (with per-question normalization flags: `case_sensitive`, `trim_whitespace`, `strip_punctuation`, `accepted_alternatives`, partial credit).
  - Linguistic Rule + Confidence: `SentenceCorrectionGrader`, `ShortAnswerGrader` (deterministic rules → optional local/AI fallback if enabled & uncertain → else `needs_review`).
  - Rubric / Teacher-Assisted: `LongAnswerGrader`, `EssayGrader`, `ListeningGrader` (objective sub-items local; open response rubric), `SpeakingGrader` (audio stored; optional local ASR or teacher review), `ImageBasedGrader` (delegates to underlying answer representation: MCQ/hotspot/text).
- **Invariants:**
  - `GradingResult` always records `raw_answer`, `normalized_answer`, `auto_score`, `final_score`, `max_score`, `correctness_status` (`correct|partial|incorrect|uncertain`), `grading_method`, `applied_rules_json`, `confidence`, `review_status` (`auto_accepted|pending_review|teacher_confirmed|teacher_overridden`).
  - Uncertain answers NEVER silently become `incorrect` or full marks.

---

## 5. Student Activity Tracking & Live Monitoring (`ActivityTracking`)

- **Ingestion:** `POST /api/v1/attempts/{attempt}/events/batch` accepts ordered client event arrays with `idempotency_key` (`UUID`), `event_type`, `question_id`, `client_timestamp`, `payload`.
- **Authoritative Ordering:** Server assigns monotonic `server_sequence` and `server_timestamp` inside a transaction; `UNIQUE (attempt_id, idempotency_key)` guarantees duplicate-free ingestion during offline retries.
- **Immutable Revisions:** Any `answer_selected` / `answer_changed` / `answer_cleared` appends a new row to `attempt_answer_revisions` (never overwriting prior revisions) and updates the current pointer on `attempt_answers`.
- **Active vs. Elapsed Time:** Background aggregation job computes `active_time_seconds` (capped idle gaps via `heartbeat`/interaction thresholds) separately from `elapsed_seconds`.
- **Live Monitoring:** Persists to MySQL first, then dispatches `AttemptActivityBroadcast` over Laravel Reverb on `private-org.{org_id}.exam.{exam_id}.monitor`.

---

## 6. Adaptive Testing Engine (`AdaptiveTesting`)

- **Phase 1–7 Default:** Transparent, deterministic **Rule-Based Adaptive Selector** (`RuleBasedAdaptiveSelector` implementing `AdaptiveSelectorInterface`):
  - Inputs: target `learning_objective_ids`, student's current `mastery` estimates, prior `attempt_answers` in session, remaining question pool, `min_questions`, `max_questions`, `target_precision`/`stop_rules`.
  - Anti-Overreaction Rule: Requires consecutive evidence threshold (`>= 2` items or weighted evidence) before stepping difficulty tier (`easy ↔ medium ↔ hard`) up or down.
  - Reproducibility: Every selected question writes an `adaptive_decisions` audit row storing `input_snapshot_json`, `candidate_pool_count`, `selection_reason_code`, and `selected_question_version_id`.
- **Future Extension:** `BktAdaptiveSelector` / `IrtAdaptiveSelector` plug into `AdaptiveSelectorInterface` only after educational validation & unit test verification.

---

## 7. Frontend & PWA Architecture

- **Bilingual & Bidirectional (`ar` / `en`):** Root `<html dir="rtl" lang="ar">` default; all UI copy loaded from JSON/PHP translation catalogs (zero hardcoded text); `<bdi>` / `dir="auto"` isolation for English terms, formulas, and numbers inside Arabic sentences.
- **Themes & Accessibility:** CSS variables for Light/Dark modes; WCAG 2.2 AA (focus rings, keyboard navigation, ARIA live announcements for timers/sync/validation errors, reduced-motion mode during exams).
- **PWA-First Student Runner:**
  - Service Worker (`Workbox` / `vite-plugin-pwa`) caches app shell + authorized offline exam snapshots.
  - **Offline Exam Guard:** Allowed ONLY when `examinations.allow_offline = true` (explicitly enabled by owner/teacher); adaptive exams default to online-only.
  - Local `IndexedDB` stores encrypted/scoped pending answers + event queue with visible sync indicator (`Synced | Pending N | Offline | Sync Conflict`) and automatic retry with `idempotency_key`.
