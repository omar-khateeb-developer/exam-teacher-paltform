# TESTING STRATEGY

- **Framework:** Pest PHP (`v4.7.8`) on PHPUnit 12 (`SQLite :memory:` locally, `MySQL 8.0` in CI).
- **Mandatory Coverage Categories (Part 25):**
  1. **Unit Tests:** Local document extractors (`TXT`, `DOCX`, anti-SSRF `URL` guard, chunker, local concept extraction).
  2. **Phase 1 (Tenancy & RBAC):** Auth, active org switch (`409` on ambiguity, `403` on unauthorized), fail-closed `TenantScope`, multi-org teacher role separation, global student identity with isolated enrollments, `TenantAwareJob`, audit logging, RTL/LTR & Light/Dark Inertia props.
  3. **Phase 2 (Sources & Content):** Taxonomy, global subject immutability, local TXT/DOCX/URL extraction, SHA-256 incremental deduplication, teacher chunk review, cross-tenant chunk IDOR protection.
  4. **Phase 3 (Question Bank):** 12-type validation, immutable `question_versions`, lifecycle state machine (`draft → under_review → approved → published`), local draft generator with source traceability.
  5. **Phases 4–5 (Exams & Tracking):** Snapshot freezing against future question edits, answer key stripping on student endpoints, immutable `attempt_answer_revisions`, idempotent `events/batch`, `allow_offline` guard + offline sync, teacher live monitor + authorization.
  6. **Phase 6 (Grading & Error Detection):** Deterministic objective grading, uncertain-answer safety (`pending_review`), English error rules + certainty tiers, teacher score override audit trail.
  7. **Phase 7 (Intelligence):** Rule-based adaptive selector (`STEP_UP_CONSECUTIVE_CORRECT`, `MAX_QUESTIONS_REACHED`, `adaptive_decisions`), BKT mastery estimation, single-answer remedial guard, small-sample (`< 10`) question analytics guard.
  8. **Phases 8–10 (AI, Billing, Reports, Admin):** External AI disabled by default, `PiiScrubber`, org AI policy & credit deduction, hybrid subscription trial/tax invoice/cancellation, local CSV/XLSX/PDF exports with tenant download isolation, SuperAdmin enforcement.
