# FunaOS — Product Requirements Document (PRD)

## 1. Scope & Phased Delivery

FunaOS is organized into 7 progressive phases. **Phase 1 (Core Foundation)** must be fully implemented, tested, and verified before Phase 2 business modules are added.

---

## 2. Phase 1: Core Platform Foundation (Current Focus)

### 2.1 Multi-Tenant & Multi-Company Engine
- **FR-1.1**: System supports single-company self-hosted and multi-tenant/multi-company isolation in the same codebase.
- **FR-1.2**: Every business-scoped table carries `tenant_id` and/or `company_id` enforced at the backend query/middleware layer (`CompanyContext` + global scopes + policy checks), never frontend-only.
- **FR-1.3**: Users may belong to multiple companies with distinct roles per company and switch active company via top navigation (`X-Company-Id` header / active company preference).
- **FR-1.4**: Tenants/companies carry configurable localization settings: default currency, timezone, date format, locale (incl. `en`, `dv`, `ar`, `fr`, `es`, `zh`), fiscal year start, and branding.

### 2.2 Unified Identity & Access Management (IAM)
- **FR-2.1**: Email/password login with Argon2id hashing, account lockout after configurable failed attempts, and login history tracking.
- **FR-2.2**: MFA (TOTP authenticator app + recovery codes) and API personal access tokens / service accounts.
- **FR-2.3**: Hybrid RBAC + ABAC permission engine supporting:
  - Module/action permissions (`module.resource.action`, e.g., `core.users.create`, `accounting.journal.post`)
  - Role inheritance + explicit per-user/per-company allow/deny overrides
  - Record-level scope rules (`all`, `company`, `department`, `own`)
  - Field-level visibility/editability rules
- **FR-2.4**: **Permission Simulator** — Administrators can preview the exact effective permissions, visible modules, record scopes, and field rules for any user in any company before applying changes.

### 2.3 Module Management Engine
- **FR-3.1**: Every application registers via `ModuleInterface` + `module.json` manifest (id, name, version, category, dependencies, permissions, navigation, settings schema, migrations, seeders).
- **FR-3.2**: Administrators can browse available modules, view dependency trees, install, enable, disable, configure, inspect module health, and uninstall modules.
- **FR-3.3**: **Safe Uninstallation** — Uninstalling a module NEVER silently deletes business data. Administrators must explicitly choose `retain_data` (archive/keep tables) or `export_and_purge` (require confirmation phrase + export snapshot).
- **FR-3.4**: Dependency enforcement blocks disabling/uninstalling a module while active dependents require it.

### 2.4 Audit Logging, Notifications, Search & Settings
- **FR-4.1**: Tamper-evident `audit_logs` recording actor, impersonator/simulator context, tenant/company, event type, target entity, before/after diffs (sensitive fields redacted), IP, user-agent, and SHA-256 hash chain (`prev_hash` + `record_hash`) to detect tampering.
- **FR-4.2**: Unified Notification Center (in-app real-time/polled feed, read/unread state, severity, action links, user preference matrix).
- **FR-4.3**: Universal Search & Command Center (`Ctrl+K` / `Cmd+K`) indexing core entities (users, companies, modules, settings, audit logs, and registered module search providers) with strict backend permission filtering.
- **FR-4.4**: Hierarchical Settings (`system` -> `tenant` -> `company` -> `user`) with typed schema validation and secret masking.

---

## 3. Phase 2–7 Application Ecosystem Summary

### Phase 2: Essential Business Applications
- **CRM**: Leads, opportunities, multi-pipeline Kanban, scoring, accounts/contacts, activity timeline, duplicate detection, AI lead summaries.
- **Contacts & Products**: Shared partner directory (customers/suppliers/contacts), product catalog, variants, UoM, price lists, tax rules.
- **Sales**: Quotations, version comparison, sales orders, recurring contracts, delivery/invoice handoff, approval workflows.
- **Purchase**: Purchase requests, RFQs, vendor comparison, POs, 3-way matching, vendor bills.
- **Invoicing & Inventory**: Customer invoices/credit notes, multi-warehouse stock moves, lot/serial/expiry tracking, reorder rules.

### Phase 3: Financial Management
- **Double-Entry Accounting**: Chart of accounts, journals, immutable posted entries (reversals only), BCmath fixed-precision decimals (`NUMERIC(20,6)`), fiscal period locks, AP/AR, bank reconciliation, fixed assets, multi-currency, P&L, Balance Sheet, Cash Flow, Trial Balance, localization packages.

### Phase 4: Workforce Management
- **HR & Payroll**: Employees, org chart, recruitment/ATS, attendance, leave policies, rosters, timesheets, deterministic auditable payroll engine with country localization packs, ESS portal.

### Phase 5: Operations & Productivity
- **Projects**, **Helpdesk** (SLA, email-to-ticket, KB), **POS** (offline-first IndexedDB + conflict-safe sync, thermal receipt/kitchen routing), **Manufacturing** (BOM, MRP, work centers, quality), **Documents & Wiki**.

### Phase 6 & 7: AI-Native OS, No-Code & Ecosystem
- **AI Orchestration**: Multi-provider (OpenAI, Gemini, Anthropic, local OpenAI-compatible), risk-tiered tool registry, confirmation gates.
- **Visual App Builder & Workflow Engine**: Sandboxed schema-driven custom models/views + node-based triggers/actions with dry-run & idempotency.
- **Developer SDK, CLI, Marketplace & SaaS Billing**.
