# FunaOS — Project Vision

## 1. Mission Statement

FunaOS is a next-generation, AI-native Enterprise Resource Planning (ERP) and Business Operating System designed to outperform legacy monoliths like Odoo in usability, architectural cleanliness, extensibility, automation, security, and deployment flexibility.

A business of any size — from a solo freelancer or neighborhood retail shop to a multi-company, multinational enterprise — should be able to operate its core functions from a single coherent platform without drowning in cluttered menus, brittle core overrides, or fragmented third-party spreadsheets.

## 2. Target Organizations

FunaOS supports progressive complexity so simple setups stay uncluttered while enterprise capabilities unlock cleanly:

- **Individuals & Freelancers**: Invoicing, expense tracking, projects, client portal, documents.
- **Startups & SMBs**: CRM, sales, purchasing, inventory, double-entry accounting, HR/payroll.
- **Retail & Hospitality**: Offline-first Point of Sale (POS), barcode/receipt hardware, table & kitchen routing, loyalty.
- **Manufacturing & Distribution**: Multi-level BOMs, MRP, work centers, lot/serial traceability, multi-warehouse logistics.
- **Services, Healthcare, Education & Nonprofits**: Appointments, field service, grant/fund accounting, project profitability, LMS/helpdesk.
- **Multi-Company & Multinational Enterprises**: Multi-entity consolidation, intercompany accounting, localized tax/payroll packages, strict RBAC/ABAC.

## 3. Core Product Philosophy

1. **Simple by default, powerful when needed** — Progressive disclosure; unused modules stay completely out of the user's way.
2. **Independent yet seamlessly integrated** — Every module exposes explicit domain contracts, events, and APIs so it works standalone or composed with others.
3. **Configuration over core modification** — Custom fields, workflows, permissions, views, and localizations live outside core source code so upgrades never break customizations.
4. **AI as an operational multiplier, never a liability** — AI assists across every module through schema-validated, permission-checked, risk-tiered tools with human approval on financial or destructive actions.
5. **Consistency across the entire OS** — Unified shell, `Cmd/Ctrl+K` command palette, universal search, unified activity/collaboration timeline, and shared table/form patterns.
6. **Non-negotiable integrity & security** — True double-entry accounting (decimal arithmetic, immutable posted entries, period locks), strict backend tenant/company isolation, and tamper-evident audit trails.
7. **Deployment freedom** — Identical codebase runs on a single-VPS Docker Compose self-hosted setup, private cloud, or multi-tenant SaaS.
8. **Sustainable modular monolith** — Clean module boundaries inside a Laravel + React monorepo, extractable into services only if scale genuinely demands it.

## 4. Strategic Differentiators Over Odoo

| Dimension | Legacy ERP (e.g. Odoo) | FunaOS |
|---|---|---|
| **UX & Navigation** | Cluttered app-switcher, inconsistent modals, slow page loads | Linear/Stripe-grade unified shell, `Cmd+K` command center, instant SPA navigation |
| **Architecture** | Tight Python ORM coupling, upgrades often break community addons | Versioned Laravel modular monolith with strict `ModuleInterface`, dependency resolver & extension hooks |
| **No-Code & Workflows** | Limited Studio / brittle server actions | Sandboxed schema-driven App Builder + visual node-based Workflow Engine with dry-run & idempotency |
| **AI Integration** | Bolted-on assistants | Provider-agnostic AI orchestration (OpenAI, Gemini, Anthropic, local) wired into permissioned tools |
| **Accounting Integrity** | Complex setup, mixed UX | Strict double-entry ledger, BCmath decimal precision, immutable postings, period locks, country packs |
| **Deployment** | Heavy stack tuning | Clean Docker Compose (PHP 8.4, Laravel, Postgres 17, Redis, Meilisearch, React/Vite) |
