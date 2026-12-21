# DECISION LOG & UNRESOLVED DECISIONS

## 1. Architectural Decision Log

| ID | Description | Reason | Alternatives Considered | Technical Impact | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **DEC-001** | Modular Monolith under `app/Modules/` with explicit service contracts | Meets Part 6 without microservice operational overhead | Microservices; standard flat `app/Models` | Clean boundaries, single deployable unit | Proposed (Spec-Aligned) |
| **DEC-002** | Shared DB + Shared Schema with fail-closed `TenantScope` & `TenantContext` | Mandated by Part 5.1; supports global student + multi-org teacher | Multi-DB per tenant; schema-per-tenant | Every tenant table carries `organization_id` | Approved by Spec |
| **DEC-003** | Explicit foreign-key/junction tables over large polymorphic relations | Mandated by Part 22 to preserve MySQL referential integrity | Laravel `morphTo` everywhere | Stronger FKs, predictable indexes | Approved by Spec |
| **DEC-004** | Immutable `question_versions` + `exam_snapshots` + `attempt_answer_revisions` | Guarantees historical reproducibility (Parts 8.4, 12.3, 13.3) | Mutable questions / overwriting answers | Slight storage increase; zero historical drift | Approved by Spec |
| **DEC-005** | Rule-based `AdaptiveSelectorInterface` first; BKT/IRT plugged in later | Mandated by Part 13.2 | Immediate uncalibrated IRT | Transparent, testable from day one | Approved by Spec |
| **DEC-006** | Frontend: Inertia.js + Vue 3 + Tailwind CSS v4 + Vite + PWA Service Worker | Best match for Part 19 offline PWA exam runner + RTL/LTR + Reverb | Blade + Livewire + Alpine.js | Requires Node/Vite build; clean offline sync | **Approved (2026-12-10)** |
| **DEC-007** | Laravel 13.46.0 (PHP 8.4.20) + Pest v4.7.8 (built on PHPUnit 12) | Latest stable Laravel compatible with host PHP 8.4; expressive isolation tests | Laravel 12; raw PHPUnit | Modern Laravel 13 skeleton + Pest Feature/Unit suites | **Approved (2026-12-10)** |
| **DEC-008** | Primary DB MySQL 8.0 (`my.ini` / `MySQL80` service); SQLite `:memory:` for isolated Pest tests | `MySQL80` is currently `Disabled/Stopped` locally; SQLite enables fast deterministic CI/unit verification while schemas target MySQL 8.0 | Requiring live MySQL for every unit test | Schema migrations kept MySQL 8.0 + SQLite compatible; run live MySQL migrate once `MySQL80` is enabled | **Adopted (Phase 1)** |

---

## 2. Unresolved Decisions Requiring Owner Input

1. **[NON-BLOCKING UNTIL LIVE MYSQL MIGRATION] Local `MySQL80` Activation:** `MySQL80` Windows service is currently `Disabled/Stopped` (requires Admin privileges to enable/start + DB credentials).
2. **[NON-BLOCKING UNTIL PHASE 10] Hybrid Subscription Model Details (Part 21):** Document the exact rules of *"the previously established hybrid subscription model"* (plan pricing dimensions, manual vs. online gateway split, AI credit top-up/expiry rules).
3. **[NON-BLOCKING UNTIL PHASE 2] Local Document Extraction Tooling:** Confirm acceptable PHP/CLI tools (e.g., `smalot/pdfparser` or `pdftotext` + `phpoffice/phpword`) for local PDF/DOCX extraction.
