# FunaOS — Testing Strategy

## 1. Test Pyramid & Coverage

| Layer | Tooling | Verified Scope |
|---|---|---|
| **Unit Tests** | PHPUnit (`tests/Unit`) | BCmath `Decimal` precision & zero-division guards; RFC 6238 `TotpService` generation & time-window verification. |
| **Security & Isolation** | PHPUnit (`tests/Feature`) | Cross-tenant/cross-company access denial, IDOR record isolation, SQL injection parameterization, login lockout, MFA challenges, RBAC/ABAC Permission Simulator, security headers, encrypted secret masking, SHA-256 audit chain tamper detection. |
| **End-to-End Business & Financial** | PHPUnit (`tests/Feature`) | Order-to-Cash (CRM -> SO -> Stock Reserve -> Deliver -> Invoice -> Partial/Final Payment -> Balanced Trial Balance & P&L), Procure-to-Pay + 3-Way Match enforcement, Immutable Journal Entries + Reversals + Period Locks + Depreciation, HR -> Leave -> Deterministic Payroll -> GL Posting, Idempotent POS Checkout, Manufacturing BOM Consumption -> Finished Goods, AI Risk-Tiered Approval Gates, Workflow Dry-Run/Idempotency, No-Code Schema Validation, SaaS Provisioning. |
| **Frontend Component & UX** | Vitest + Testing Library | Zod form validation, MFA challenge state transition, `DataTable` filtering & density toggle, `CommandPalette` keyboard filtering. |
| **CI Pipeline** | GitHub Actions (`.github/workflows/ci.yml`) | Runs PostgreSQL 17 backend test suite and Node 22 frontend Vitest + `tsc -b && vite build`. |
