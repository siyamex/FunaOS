# FunaOS — Architecture Decision Records (DECISIONS.md)

## ADR-001: Modular Monolith with Laravel 12 + React 19 SPA
- **Context**: Need high developer velocity, strict ACID transactions across ERP domains (e.g. Inventory + Accounting), and clean future extractability.
- **Decision**: Build a Laravel 12 modular monolith (`backend/app/Core` + `backend/app/Modules`) paired with a decoupled React + TypeScript + Vite SPA (`apps/frontend`).
- **Consequences**: Zero distributed-transaction overhead in Phases 1–5; strict module boundaries enforced via `ModuleInterface` and domain contracts.

## ADR-002: PostgreSQL 17 Primary Database with `DECIMAL(20,6)` + `bcmath`
- **Context**: Double-entry accounting, multi-currency, and inventory costing cannot tolerate floating-point rounding drift.
- **Decision**: Standardize on PostgreSQL 17 for production with `DECIMAL(20,6)` columns and PHP `bcmath` arithmetic helpers. Use JSONB only for genuinely dynamic schemas (module configs, field rules, audit diffs), never to avoid relational FKs.

## ADR-003: Dual Tenancy Strategy (`tenant_id` + `company_id` Shared DB Default)
- **Context**: Must support single-company self-hosted, multi-company enterprises, and multi-tenant SaaS cleanly.
- **Decision**: Implement enforced `tenant_id` and `company_id` row-level scoping via `CompanyContext` + global scopes + middleware in Phase 1, with `isolation_mode` metadata on `tenants` enabling future database-per-tenant routing cleanly.

## ADR-004: Safe Module Uninstallation Policy
- **Context**: Accidental module removal in ERPs can destroy years of regulated financial or operational history.
- **Decision**: Uninstalling a module defaults to `retain_data` (`uninstalled_retained`). Destructive cleanup (`export_and_purge`) requires explicit confirmation text and records an export snapshot event in the audit trail.

## ADR-005: Hash-Chained Tamper-Evident Audit Logs
- **Context**: Compliance and enterprise governance require proof that audit records were not silently modified.
- **Decision**: Every `audit_logs` row stores `prev_hash` and `record_hash` (SHA-256 over canonical fields + previous hash), paired with a verification endpoint.

## ADR-006: Platform Naming (`FunaOS`)
- **Context**: Workspace located at `d:\projects\funa`.
- **Decision**: Name the default platform distribution `FunaOS`, while keeping all branding, company names, logos, and theme tokens 100% tenant/company-configurable.
