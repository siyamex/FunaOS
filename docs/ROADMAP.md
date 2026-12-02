# FunaOS — Development Roadmap

## Phase 1: Core Platform Foundation *(Current Phase)*
- Monorepo & Docker Compose infrastructure (PHP 8.4, Laravel 12, Postgres 17, Redis, Meilisearch, Nginx, React/Vite)
- Multi-tenant & multi-company context isolation + departments + localizations
- Unified IAM: Login, lockout, TOTP MFA, Sanctum API tokens, RBAC + inheritance + overrides + record/field scopes + Permission Simulator
- Module Management Engine: `ModuleInterface`, manifest, dependency resolver, install/enable/disable/configure/safe-uninstall, health checks
- Tamper-evident hash-chained Audit Log + integrity verifier
- Notification Engine, Hierarchical Settings, Universal Search, `Cmd+K` Command Center, Role-aware Smart Dashboard
- Full automated backend & frontend test suite + verified build

## Phase 2: Essential Business Applications
- `contacts` (Shared Customers/Suppliers/Contacts + deduplication)
- `products` (Products, Variants, Categories, UoM, Price Lists)
- `crm` (Leads, Opportunities, Multi-Pipeline Kanban, Activities)
- `sales` (Quotations, Sales Orders, Approval Workflows)
- `purchase` (Requests, RFQs, POs, 3-Way Match)
- `invoicing` & `inventory` (Customer Invoices, Multi-Warehouse Stock Moves, Lot/Serial)

## Phase 3: Double-Entry Accounting & Finance
- `accounting` (Chart of Accounts, Journals, Immutable Postings, Reversals, AP/AR, Bank Reconciliation, Fixed Assets, Multi-Currency, Fiscal Period Locks, P&L / Balance Sheet / Cash Flow / Trial Balance, Localization Packs)

## Phase 4: Workforce Management
- `hr` & `payroll` (Employees, Org Chart, Recruitment, Attendance, Leave Policies, Rosters, Deterministic Payroll Engine + Localization Packs, ESS Portal)

## Phase 5: Operations & Productivity
- `projects`, `helpdesk`, `pos` (offline-first + conflict-safe sync), `manufacturing` (BOM/MRP/Work Centers), `documents` & Wiki

## Phase 6: AI-Native & Low-Code Platform
- Provider-agnostic AI Orchestrator + Risk-Tiered Tool Registry
- Visual No-Code Application Builder (sandboxed schema-driven models/views)
- Node-based Workflow Automation Engine (dry-run, retries, idempotency)
- Integrated Custom Report & BI Builder

## Phase 7: Ecosystem & SaaS Commercialization
- Developer SDK & Module CLI
- Application & Localization Marketplace
- SaaS Tenant Provisioning, Quotas & Subscription Billing
