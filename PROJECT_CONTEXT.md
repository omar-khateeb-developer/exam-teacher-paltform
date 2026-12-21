# PROJECT_CONTEXT.md

- **Project:** AI-Assisted, Local-First Educational Assessment & Learning Analytics SaaS (Arabic RTL primary / English LTR secondary).
- **Status:** Phases 0–11 implemented locally & verified with Pest + Vite build; awaiting owner approval before Git push / VPS deployment.
- **Stack:** Laravel `13.46.0` (PHP `8.4.20`), Sanctum `4.5.0`, Inertia `3.8.0` + Vue 3 + Tailwind CSS v4 + Vite 8 + PWA (`public/sw.js`, `IndexedDB`), `smalot/pdfparser 2.15.0`, Pest `4.7.8`. Target DB: MySQL 8.0 (`ci.yml` tests MySQL 8.0; local `MySQL80` service disabled so local Pest runs on `SQLite :memory:`).
- **Implemented Modules (`app/Modules/`):**
  - `IdentityAuth`, `Organizations`, `Memberships`, `People`, `Academics`, `Audit`
  - `Taxonomy`, `Subjects`, `LearningObjectives`, `Sources`, `DocumentProcessing`, `Content`
  - `QuestionBank`, `QuestionGeneration`, `Examinations`, `ExamDelivery`, `ActivityTracking`
  - `Grading`, `ErrorDetection`, `Mastery`, `AdaptiveTesting`, `Remedial`, `Analytics`
  - `AiGovernance`, `Billing`, `Reporting`, `Notifications`, `SystemAdmin`
- **Core Invariants:**
  - Fail-closed `TenantScope` + `BelongsToOrganizationOrGlobal` + `ResolveTenantContext` + `TenantAwareJob`.
  - External AI disabled by default (`AI_EXTERNAL_ENABLED=false`), routed solely through `AiOrchestrator` + `PiiScrubber`.
  - Immutable `question_versions`, `exam_snapshots`, `attempt_events` (`idempotency_key`), `attempt_answer_revisions`, `adaptive_decisions`, `mastery_snapshots`, `audit_logs`.
- **Key Docs:** `docs/SYSTEM_ARCHITECTURE.md`, `docs/DATABASE_DESIGN.md`, `docs/API_SPECIFICATION.md`, `docs/SECURITY_MODEL.md`, `docs/TESTING_STRATEGY.md`, `docs/AI_GOVERNANCE.md`, `docs/ALGORITHMS_SPECIFICATION.md`, `docs/DEPLOYMENT_GUIDE.md`, `docs/IMPLEMENTATION_STATUS.md`.
