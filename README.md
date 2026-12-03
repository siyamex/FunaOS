<p align="center">
  <img src="docs/assets/funaos-icon.svg" alt="FunaOS Logo" width="104" height="104" />
</p>

<h1 align="center">FunaOS</h1>

<p align="center">
  <strong>AI-Native, Modular Enterprise Resource Planning & Business Operating System</strong>
</p>

<p align="center">
  <a href="https://github.com/siyamex/FunaOS/actions/workflows/ci.yml">
    <img src="https://img.shields.io/github/actions/workflow/status/siyamex/FunaOS/ci.yml?branch=main&style=for-the-badge&logo=githubactions&logoColor=white&label=CI" alt="CI Status" />
  </a>
  <img src="https://img.shields.io/badge/Laravel-12-FF2D20?style=for-the-badge&logo=laravel&logoColor=white" alt="Laravel 12" />
  <img src="https://img.shields.io/badge/PHP-8.2%20%7C%208.4-777BB4?style=for-the-badge&logo=php&logoColor=white" alt="PHP 8.2+" />
  <img src="https://img.shields.io/badge/React-19-61DAFB?style=for-the-badge&logo=react&logoColor=black" alt="React 19" />
  <img src="https://img.shields.io/badge/TypeScript-5.8-3178C6?style=for-the-badge&logo=typescript&logoColor=white" alt="TypeScript 5.8" />
  <img src="https://img.shields.io/badge/Tailwind_CSS-v4-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white" alt="Tailwind CSS v4" />
  <img src="https://img.shields.io/badge/PostgreSQL-17-4169E1?style=for-the-badge&logo=postgresql&logoColor=white" alt="PostgreSQL 17" />
  <img src="https://img.shields.io/badge/Redis-Cache%20%26%20Queues-DC382D?style=for-the-badge&logo=redis&logoColor=white" alt="Redis" />
  <img src="https://img.shields.io/badge/Meilisearch-Search-FF5CAA?style=for-the-badge&logo=meilisearch&logoColor=white" alt="Meilisearch" />
  <img src="https://img.shields.io/badge/Backend_Tests-108_Passed_(1300_Assertions)-10B981?style=for-the-badge&logo=phpunit&logoColor=white" alt="Backend Tests" />
  <img src="https://img.shields.io/badge/Frontend_Tests-66_Passed_(Vitest)-6E9F18?style=for-the-badge&logo=vitest&logoColor=white" alt="Frontend Tests" />
  <img src="https://img.shields.io/badge/License-MIT-slate?style=for-the-badge" alt="MIT License" />
</p>

---

**FunaOS** is a full-stack, multi-tenant, modular monolith Business Operating System built with **Laravel 12**, **PostgreSQL 17**, **Redis**, **Meilisearch**, and **React 19 + TypeScript + Vite + Tailwind CSS**. Designed for deterministic financial accuracy (`bcmath` arithmetic), cryptographic audit integrity, pluggable ERP modules, industry verticals, and governed AI automation.

---

## ✨ Key Capabilities

- **🏢 Multi-Tenant & Multi-Company Isolation**: Strict tenant/company scoping (`X-Company-Id`), company-level IP allowlists (CIDR matching), tenant provisioning, export & suspension lifecycle, and permission-aware universal search.
- **🔐 Enterprise Security & IAM**: Sanctum bearer auth with 5-attempt lockout, RFC 6238 TOTP MFA, WebAuthn passkeys (with monotonic replay protection), OIDC SSO secret masking, role inheritance & permission simulator, plus tamper-evident **hash-chained immutable Audit Logs** with formula-sanitized CSV exports.
- **📒 Deterministic Double-Entry Accounting**: `bcmath`-backed decimal math (`Decimal` helper), balanced journal entries, period locks, multi-currency FX rates, department budgets & variance analysis, trial balance / cash flow exports, and AR dunning reminders.
- **🧩 25+ Modular Business Domains & Verticals**: Install/enable/uninstall modules safely per tenant (`retain_data` or confirmation-gated `export_and_purge`), spanning Supply Chain, HR/Payroll, POS, Manufacturing, SaaS Billing, Compliance, and Healthcare/Education/NGO verticals.
- **🤖 Governed AI, Workflows & No-Code Builder**: Natural-language workflow drafting with dry-run validation, publish/unpublish lifecycle & idempotent execution tracking, dynamic custom-app schema builder, webhook HMAC secret rotation, and live BI exports.

---

## 🗂️ Module Suite

| Domain | Included Modules & Highlights |
| :--- | :--- |
| **Core Platform** | IAM & RBAC Simulator, Company Switcher, App Modules Manager, Immutable Audit Logs, Encrypted Settings, Outbound Webhooks (`HMAC-SHA256` + secret rotation + CSV), Real-time Notifications |
| **Finance & Billing** | Double-Entry Accounting, Budgets & FX Rates, Invoicing & Credit/Debit Notes (Draft Cancel + AR Dunning + CSV), Recurring Subscriptions & MRR, Expense Claims |
| **Commerce & Supply Chain** | Contacts 360 Statement & CSV, Products & Volume/Customer Price Lists, Multi-Warehouse Inventory & Stock Transfers + Lot/Serial Traceability, Sales Orders & Reservations, Purchase Orders, POS Registers & Shift Z-Reports |
| **Operations & Workforce** | HR & Leave Approvals, Deterministic Payroll GL & Bank CSV, Projects & Timesheets, Helpdesk & SLA Tracking, Manufacturing & MRP Availability, Fleet & Vehicle Maintenance, Enterprise Asset Registry |
| **Verticals & Growth** | CRM Weighted Pipeline, Email Marketing & Consent Management, E-Commerce & Storefront Checkout, Website & Blog CMS, Documents & Knowledge Wiki (Binary Uploads + Index CSV), Healthcare Encounters, Education Courses & Grading, NGO Grants & Restricted Funds |
| **Platform Ecosystem** | Governed AI Assistant, Node Workflow Automation Engine, No-Code Custom App Builder, CSV Data Migration & Validation Reports, BI Reports, Partner Portal, Marketplace & SaaS Tenant Admin |

---

## 🏗️ Repository Structure

```text
funa/
├── apps/
│   └── frontend/            # React 19 + TypeScript + Vite + Tailwind CSS v4 SPA & Playwright E2E
├── backend/                 # Laravel 12 Modular Monolith API, Domain Services & PHPUnit Suite
├── packages/
│   └── sdk/                 # FunaOS Module Manifest & SDK utilities
├── infrastructure/
│   ├── docker/              # PHP 8.4-FPM & Node 22 container definitions
│   └── nginx/               # Reverse proxy configuration (port 8080)
├── docs/                    # Architecture, PRD, API Spec, Security Model & Implementation Status
├── scripts/                 # PostgreSQL/storage backup & restore scripts
├── .github/workflows/       # GitHub Actions CI (PostgreSQL 17 backend + Vitest/Vite frontend)
└── docker-compose.yml       # Full stack: Nginx, Backend, Queue Worker, Frontend, Postgres, Redis, Meilisearch
```

---

## 🚀 Quick Start

### Option 1: Docker Compose (Full Production-Like Stack)

1. Copy environment config:
   ```bash
   cp .env.example .env
   ```
2. Start all services (**Nginx**, **Backend**, **Worker**, **Frontend**, **PostgreSQL 17**, **Redis**, **Meilisearch**):
   ```bash
   docker compose up -d --build
   ```
3. Run database migrations and seed initial tenant data:
   ```bash
   docker compose exec backend php artisan migrate --seed
   ```
4. Open the application:
   - **Web App**: `http://localhost:8080` (Vite dev port: `http://localhost:5173`)
   - **REST API**: `http://localhost:8080/api/v1`

---

### Option 2: Local Development (Without Docker)

#### Backend (`backend/`)
> Requires **PHP >= 8.2** (with `bcmath`, `mbstring`, `pdo_sqlite` or `pdo_pgsql`) and **Composer**.

```bash
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

#### Frontend (`apps/frontend/`)
> Requires **Node.js >= 20** (Node 22 recommended in CI).

```bash
cd apps/frontend
npm install
npm run dev
```

*(If running Laravel on a custom port such as `18000`, set `VITE_API_PROXY_TARGET=http://127.0.0.1:18000` before `npm run dev`.)*

### Default Seeded Demo Credentials

| Role | Email | Password |
| :--- | :--- | :--- |
| **Platform Admin** | `admin@funaos.local` | `Admin@123456` |

---

## 🧪 Verification & Quality Gates

All core suites are verified in CI via [`.github/workflows/ci.yml`](.github/workflows/ci.yml):

| Suite | Command | Latest Verified Result |
| :--- | :--- | :--- |
| **Backend Unit & Feature (`backend/`)** | `php artisan test` | **108 passed (1,300 assertions)** |
| **Frontend Vitest (`apps/frontend/`)** | `npm test` | **66 passed across 2 test files** |
| **TypeScript & Vite Build (`apps/frontend/`)** | `npm run build` | **2,239 modules built cleanly** |
| **End-to-End (`apps/frontend/`)** | `npx playwright test` | Configured against live stack (`e2e/`) |

---

## 📚 Documentation

- [Project Vision](docs/PROJECT_VISION.md) — Core goals & product philosophy
- [Product Requirements (PRD)](docs/PRD.md) — Functional specifications across modules
- [System Architecture](docs/ARCHITECTURE.md) — Modular monolith boundaries & tenancy design
- [Database Design](docs/DATABASE_DESIGN.md) — Relational schema, constraints & indexing
- [Module Architecture](docs/MODULES.md) — Manifest contracts & safe lifecycle policies
- [API Specification](docs/API_SPECIFICATION.md) — REST endpoints, filters, CSV exports & error codes
- [Security & Threat Model](docs/SECURITY.md) — Auth, MFA, WebAuthn, formula CSV sanitization & audit chains
- [Testing Strategy](docs/TESTING_STRATEGY.md) — PHPUnit, Vitest & Playwright coverage strategy
- [Implementation Status](docs/IMPLEMENTATION_STATUS.md) — Phase-by-phase delivery & verification log
- [Deployment & Backup](docs/DEPLOYMENT_AND_BACKUP.md) — Container & backup runbooks
- [Developer SDK](docs/DEVELOPER_SDK.md) — Building custom FunaOS modules
- [User Guide](docs/USER_GUIDE.md) — Operator workflows across ERP modules
- [Development Roadmap](docs/ROADMAP.md) & [Architecture Decisions](docs/DECISIONS.md)

---

## 📄 License

Distributed under the **MIT License**.
