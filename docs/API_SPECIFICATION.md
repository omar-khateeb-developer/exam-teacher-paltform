# API SPECIFICATION & BOUNDARIES

**Base Prefix:** `/api/v1`  
**Authentication:** Laravel Sanctum (Session-backed SPA cookie for web/PWA + Bearer tokens for API clients)  
**Tenant Header:** `X-Organization-Id` (validated against `organization_memberships` for authenticated user; never trusted blindly)

---

## 1. Cross-Cutting Conventions

- **Response Envelope (Success):**
  - Single resource: `{ "data": { ... }, "meta": { "locale": "ar", "organization_id": 12 } }`
  - Collection (Cursor/LengthAware Pagination): `{ "data": [...], "meta": { "current_page": 1, "per_page": 25, "total": 120 }, "links": { ... } }`
- **Error Envelope:**
  - `{ "error": { "code": "TENANT_ACCESS_DENIED", "message": "...", "details": { ... } } }`
- **Filtering & Sorting:** Explicit allowlisted query parameters (`?filter[status]=...&sort=-created_at&per_page=25`, max `per_page=100`).
- **Idempotency:** Required via `Idempotency-Key` header (or per-item `idempotency_key`) on `/attempts/{attempt}/events/batch`, `/attempts/{attempt}/submit`, and billing actions.
- **Rate Limiting:** Named limiters (`auth`: 10/min, `exam-events`: 120/min per attempt, `ai-ops`: org-policy capped, `exports`: 10/min).
- **Transformers:** Strict Laravel `JsonResource` classes only—never return raw Eloquent models.

---

## 2. Module Endpoint Boundaries (v1)

| Group | Base Route | Core Operations | Phase |
| :--- | :--- | :--- | :--- |
| Auth & Context | `/api/v1/auth/*`, `/api/v1/context/organization` | Login, logout, current user, switch active organization | 1 |
| Orgs & Branches | `/api/v1/organizations`, `/api/v1/branches` | Org profile/settings, branch CRUD | 1 |
| Memberships & Roles | `/api/v1/memberships`, `/api/v1/roles` | Invite/assign/suspend members, scoped roles | 1 |
| People & Classes | `/api/v1/students`, `/api/v1/teachers`, `/api/v1/classes` | Profiles, guardian links, enrollments | 1 |
| Taxonomy & Sources | `/api/v1/taxonomy/*`, `/api/v1/sources/*` | Subjects, levels, grades, LOs, source upload/status | 2 |
| Content & Questions | `/api/v1/content/*`, `/api/v1/questions/*` | Concepts, question CRUD, lifecycle transitions, versions | 2–3 |
| Exams & Delivery | `/api/v1/examinations/*`, `/api/v1/attempts/*` | Publish snapshot, start attempt, save answer, adaptive next, submit, offline sync | 4–5 |
| Tracking & Monitor | `/api/v1/attempts/{id}/events/batch`, `/api/v1/monitor/*` | Idempotent event batching, live session inspection | 5 |
| Grading & Errors | `/api/v1/grading/*`, `/api/v1/error-rules/*` | Teacher review/override, grammar rule CRUD & test | 6 |
| Mastery & Remedial | `/api/v1/mastery/*`, `/api/v1/remedial/*` | Student skill timeline, remedial assignments | 7 |
| Analytics & Reports | `/api/v1/analytics/*`, `/api/v1/reports/*` | Student/class/question views, async PDF/XLSX/CSV export | 7, 10 |
| AI Governance & Billing | `/api/v1/ai-policy/*`, `/api/v1/billing/*` | Org AI controls, usage logs, plans/invoices/credits | 9–10 |
| Audit & Admin | `/api/v1/audit-logs`, `/api/v1/admin/*` | Immutable audit query, super-admin tenant management | 1, 10 |
