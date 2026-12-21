# DEVELOPMENT ROADMAP & PHASE 1 ACCEPTANCE CRITERIA

## 1. Phased Implementation Roadmap

| Phase | Scope (Modules) | Primary Exit Gate |
| :--- | :--- | :--- |
| **Phase 0** | Discovery, Audit, System/DB/API/Security Architecture, Decisions | Owner sign-off on Phase 0 docs & unresolved decisions |
| **Phase 1** | SaaS Foundation: Auth, Orgs, Branches, Memberships, RBAC, Isolation, People, Classes, Enrollments, Audit Logs | Cross-tenant isolation + RBAC + CRUD tests pass |
| **Phase 2** | Subjects, Taxonomy (Levels/Grades), Learning Objectives, Sources, Local Doc Processing, Content | Local PDF/DOCX/TXT extraction + chunk traceability tests pass |
| **Phase 3** | Question Bank (12 types), Versioning, Lifecycle (`Draft→Published`), Source Traceability | Validation + immutable versioning + approval tests pass |
| **Phase 4** | Exam Management, Snapshots, Traditional Delivery, Student PWA Shell | Reproducible snapshot + exam submission tests pass |
| **Phase 5** | Activity Tracking, Answer Revisions, Active Time, Offline Sync, Reverb Live Monitoring | Idempotency + revision history + offline conflict tests pass |
| **Phase 6** | Grading Engine (`GradingStrategyInterface`), Normalization, English Error Rules, Manual Review | Deterministic grading + uncertain-answer safety tests pass |
| **Phase 7** | Knowledge Mastery, Rule-Based Adaptive Engine, Remedial Learning, Student/Class Analytics | Reproducible adaptive decisions + mastery traceability tests pass |
| **Phase 8** | Optional Local Models (Ollama/Whisper/Embeddings — resource-gated) | Validated accuracy/resource benchmarks pass |
| **Phase 9** | External AI Governance (`AiOrchestrator`, PII scrubbing, budgets, fallback) | AI-disabled operation + policy enforcement tests pass |
| **Phase 10** | Reports (PDF/XLSX/CSV), Subscriptions/Billing, Notifications, Operational Admin | Local exports + billing entitlement/trial/grace tests pass |
| **Phase 11** | Production Readiness: Security audit, perf/N+1 check, WCAG 2.2 AA, CI/CD, Backup/Restore | Full acceptance suite + deployment runbook verified |

---

## 2. Phase 1 Acceptance Criteria (Strict Definition of Done)

Phase 1 is complete ONLY when all of the following are implemented and verified with automated tests (`Pest`/`PHPUnit`):
1. **Repository & Tooling:** Git initialized, Laravel 12 + MySQL 8.0 configured, testing suite running cleanly, Arabic (`rtl`) / English (`ltr`) localization foundation ready.
2. **Identity & Multi-Org Context:** Users authenticate securely; teachers can belong to 2+ organizations with different roles; explicit active organization switching works cleanly.
3. **Organizations, Branches & RBAC:** Org Owners/Admins can manage branches, invite/assign/suspend memberships, and enforce module permissions via Laravel Policies.
4. **Global Student Identity & Enrollments:** A student has one `student_profiles` identity and independent `class_enrollments` across classes/organizations without leaking records across orgs.
5. **Cross-Tenant Isolation Verification:** Automated Feature Tests prove Org A user (including multi-org teacher when active in Org A) receives `403`/`404` when reading or mutating Org B branches, classes, enrollments, or students; `TenantAwareJob` restores context.
6. **Audit Trail:** Permission changes, membership updates, and student record updates write immutable `audit_logs` entries.

---

## 3. Initial Risk Register

| Risk | Severity | Mitigation |
| :--- | :--- | :--- |
| Cross-tenant data leak via missing scope or raw query | Critical | Fail-closed `TenantScope` + mandatory cross-tenant test suite per module |
| Workspace path with spaces (`exam teacher paltform`) breaks CLI/build scripts | Medium | Quote all paths in scripts/CI; verify Vite/Herd early in Phase 1 |
| Offline exam clock manipulation / duplicate sync | High | Server-authoritative timestamps/sequences + `idempotency_key` + `allow_offline` opt-in |
| Local `MySQL80` stopped & Redis absent | Medium | Confirm DB credentials & queue driver (`database` locally, `redis` in staging/prod) before Phase 1 |
| Undefined hybrid subscription commercial rules (Part 21) | Medium | Document & get owner confirmation before Phase 10 (non-blocking for Phase 1) |
