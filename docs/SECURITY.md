# FunaOS — Security Architecture & Threat Model

## 1. Security Principles (OWASP ASVS Aligned)

1. **Deny-by-default authorization**: Every API endpoint enforces authentication (`auth:sanctum`), active company membership (`ResolveTenantAndCompany`), and explicit permission checks (`core.*` / `<module>.*`).
2. **Backend-enforced tenant & company isolation**: Every tenant/company-owned Eloquent query is bound to `CompanyContext`; cross-tenant IDs return `404`/`403` without leaking existence.
3. **Tamper-evident audit trail**: Every login attempt, permission change, role edit, module lifecycle change, settings update, and sensitive action emits an `audit_logs` record linked via SHA-256 hash chain (`record_hash = sha256(prev_hash | tenant_id | actor_id | event | payload | created_at)`). Ordinary admins have read-only access to audit logs.
4. **No plaintext secrets**: Passwords use Argon2id (`PASSWORD_ARGON2ID`); MFA secrets, integration credentials, and encrypted settings use Laravel `Crypt` (AES-256-GCM / AES-256-CBC + HMAC). Secrets are never returned in API responses.
5. **Account abuse protection**: Failed login tracking with exponential/threshold lockout, rate-limited auth endpoints, Sanctum token scoping, and full login history.
6. **AI & Extension Guardrails**: Future AI tools and no-code actions run exclusively under the invoking user's resolved `PermissionEvaluator`, never bypassing RBAC/ABAC or direct SQL safety.

## 2. Threat Model Matrix

| Threat | Mitigation |
|---|---|
| **IDOR / Cross-Tenant Data Access** | Mandatory `tenant_id` scoping + `company_user` membership verification + UUID primary keys. |
| **Privilege Escalation via Role/Override Tampering** | Only users with `core.iam.manage` can modify roles/overrides; cannot grant permissions higher than system definitions; full audit trail + permission simulator verification. |
| **Brute Force & Credential Stuffing** | Strict rate limiting on `/auth/login`, account lockout after 5 consecutive failures, TOTP MFA, login history alerts. |
| **XSS / Injection** | React automatic escaping, CSP & security headers middleware (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`), Eloquent parameterized queries, Zod + Laravel FormRequest validation. |
| **Silent Audit Tampering** | Append-only `AuditLogService`, no UPDATE/DELETE endpoints or model methods exposed, cryptographic hash chain verification endpoint (`/audit-logs/verify`). |
| **Accidental Data Loss on Module Uninstall** | Default `retain_data` policy; `export_and_purge` requires explicit confirmation string and creates export snapshot metadata. |
