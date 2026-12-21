# SECURITY & PRIVACY MODEL

## 1. Tenant Isolation Defense-in-Depth

1. **Middleware Gate (`ResolveTenantContext`):** Verifies active membership (`organization_memberships.status = 'active'`) before controller execution; returns `403` on mismatched or unauthorized `X-Organization-Id`.
2. **Query Layer (`BelongsToOrganization`):** Global scope automatically filters by `organization_id` and fails closed if `TenantContext` is missing.
3. **Authorization Layer (`Policies`):** Every Policy verifies BOTH permission code AND `$model->organization_id === $tenantContext->organizationId()`.
4. **Student & Parent Boundaries:** Students can access ONLY their own `exam_attempts`, `grading_results` (once released), `mastery_snapshots`, and `remedial_assignments`; Parents can access ONLY verified `parent_student_links`.
5. **Independent / Multi-Org Teachers:** A teacher switching from Org A to Org B receives a clean context switch; queries, cache keys (`org:{id}:*`), Reverb channels, and file paths (`tenants/{org_id}/...`) change atomically.

## 2. Minor Privacy & Data Minimization (Part 20.1)

- Store minimal student PII (`name`, `global_student_code`, `birth_year`, `is_minor`, `guardian_consent_status`).
- Never send student names, emails, phones, or `global_student_code` to external AI providers (`PiiScrubber` runs before any `AiOrchestrator` outbound call).
- Event tracking captures strictly assessment interactions (no webcam/microphone/keylogger surveillance outside explicit `speaking` question recordings).

## 3. Application & Transport Security

- Passwords hashed with `Argon2id` / `bcrypt`; CSRF + `HttpOnly`/`SameSite=Lax` cookies for SPA; strict FormRequest validation + MIME/magic-byte validation on file uploads; private non-public disk storage for uploaded sources and student audio.
- Immutable `audit_logs` recorded synchronously (or queued with guaranteed commit) for: grade overrides, question approvals, exam publish/config edits, permission changes, student profile edits, AI invocations, and report exports.
