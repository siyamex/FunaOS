<p align="center">
  <img src="docs/assets/funaos-icon.svg" alt="FunaOS Logo" width="110" height="110" />
</p>

<h1 align="center">FunaOS</h1>

<p align="center">
  <strong>AI-Native, Multi-Tenant Business Operating System & Modular ERP with an Apple Liquid Glass Workspace</strong>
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
  <img src="https://img.shields.io/badge/Meilisearch-Instant_Search-FF5CAA?style=for-the-badge&logo=meilisearch&logoColor=white" alt="Meilisearch" />
</p>

<p align="center">
  <img src="https://img.shields.io/badge/Backend_Tests-124_Passed_(1587_Assertions)-10B981?style=for-the-badge&logo=phpunit&logoColor=white" alt="Backend Tests" />
  <img src="https://img.shields.io/badge/Frontend_Tests-79_Passed_(100%25_Pages_%2B_SDK)-6E9F18?style=for-the-badge&logo=vitest&logoColor=white" alt="Frontend Tests" />
  <img src="https://img.shields.io/badge/Playwright_E2E-Verified_Live-2EAD33?style=for-the-badge&logo=playwright&logoColor=white" alt="Playwright E2E" />
  <img src="https://img.shields.io/badge/Vite_Build-2241_Modules_OK-646CFF?style=for-the-badge&logo=vite&logoColor=white" alt="Vite Build" />
  <img src="https://img.shields.io/badge/ERP_Modules-36+_Enabled-8B5CF6?style=for-the-badge" alt="36+ ERP Modules" />
  <img src="https://img.shields.io/badge/UI-Apple_Liquid_Glass-0EA5E9?style=for-the-badge&logo=apple&logoColor=white" alt="Apple Liquid Glass UI" />
  <img src="https://img.shields.io/badge/License-MIT-slate?style=for-the-badge" alt="MIT License" />
</p>

---

**FunaOS** is a full-stack, multi-tenant, modular monolith Business Operating System built with **Laravel 12**, **PostgreSQL 17**, **Redis**, **Meilisearch**, and **React 19 + TypeScript + Vite + Tailwind CSS v4**. Built to pair **deterministic double-entry financial engineering (`bcmath`)** and **cryptographic audit integrity** with an ultra-approachable **Apple Liquid Glass workspace** that is faster and easier to navigate than legacy ERPs.

---

## 📸 Interface Showcase

### Workspace Overview & Quick Launch Dock
Translucent floating Liquid Glass navigation, colorful gradient squircle app icons, instant sidebar jump-search, 1-click common workflows, live financial telemetry, and system diagnostics.

<p align="center">
  <img src="docs/assets/screenshots/dashboard.png" alt="FunaOS Liquid Glass Workspace Dashboard" width="100%" />
</p>

| App Launchpad (`Apps` Drawer) | Apple Liquid Glass Sign-In |
| :---: | :---: |
| <img src="docs/assets/screenshots/launchpad.png" alt="FunaOS App Launchpad Modal" width="100%" /> | <img src="docs/assets/screenshots/login.png" alt="FunaOS Liquid Glass Sign In" width="100%" /> |
| *Category-filtered visual launcher with 1-click favorite pinning & plain-English descriptions* | *Frosted elevated auth surface with TOTP MFA & development seed quick-fill* |

---

## ✨ What Makes FunaOS Different

| Capability | Traditional / Legacy ERPs | **FunaOS** |
| :--- | :--- | :--- |
| **Navigation & UX** | Nested technical menus & flat grey icon walls | **Apple Liquid Glass** shell, visual App Launchpad, sidebar `Jump to app...` & `⌘K` Command Center |
| **Financial Arithmetic** | Float rounding risk across multi-step tax & currency ops | Mandatory **6-scale `bcmath` (`Decimal`)** math engine + immutable posted journals + period locks |
| **Audit & Exports** | Plain DB logs with unescaped CSV cell risks | **SHA-256 hash-chained immutable Audit Log** + formula-injection-neutralized (`CsvExport`) streams across 30+ modules |
| **Multi-Company Governance** | Complex session switching or siloed instances | Single-header **`X-Company-Id`** scoping, strict company-membership enforcement & per-tenant CIDR IP allowlists |
| **Module Lifecycle** | Risky destructive uninstalls | Safe per-tenant lifecycle: **`retain_data`** or confirmation-gated **`export_and_purge`** with dependency guards |
| **AI Automation** | Unchecked LLM calls or disconnected chat sidebars | **Risk-tiered Tool Registry** requiring explicit human **Approve / Reject** previews & audit logs |

---

## 🏗️ System Architecture

```mermaid
flowchart LR
  subgraph Client["Frontend SPA · React 19 + Vite + Tailwind v4"]
    UI["Liquid Glass AppShell\nLaunchpad & ⌘K Command Center"]
    Store["Zustand + TanStack Query\nX-Company-Id Scoping"]
    Copilot["AI Copilot Drawer\nApprove / Reject Gate"]
  end

  subgraph Edge["API Gateway & Security Middleware"]
    Auth["Sanctum Bearer + Lockout\nTOTP MFA · WebAuthn · OIDC SSO"]
    Tenancy["CompanyContext Middleware\nCIDR IP Allowlist · W3C Traceparent"]
    IAM["PermissionEvaluator\nInherited Roles + User Overrides"]
  end

  subgraph Core["Laravel 12 Modular Monolith Engine"]
    Mod["ModuleRegistry & SDK Manifests\nSafe Install / Configure / Purge"]
    Ledger["Accounting & Invoicing\nDouble-Entry · Budgets · AR Dunning"]
    Supply["Supply Chain & MRP\nMulti-Warehouse · Transfers · Lots · BOM"]
    Audit["Immutable SHA-256 Audit Chain\n+ Formula-Safe CsvExport"]
  end

  subgraph Data["Data & Async Infrastructure"]
    PG[("PostgreSQL 17\n(SQLite local dev)")]
    RD[("Redis\nCache · Queues · Broadcast")]
    MS[("Meilisearch\nPermissioned Search")]
    LLM["External LLM Providers\nEncrypted Keys"]
  end

  UI --> Store --> Auth --> Tenancy --> IAM --> Mod
  IAM --> Ledger & Supply & Audit
  Copilot --> Auth
  Mod & Ledger & Supply & Audit --> PG & RD & MS
  Copilot -.-> LLM
```

---

## 🧩 Complete Module Ecosystem (`36+` Active Modules)

<details open>
<summary><strong>Core Platform, Security & Developer Ops</strong></summary>

- **IAM & RBAC Simulator**: Multi-company user directory, role inheritance, per-user/per-company allow/deny overrides, live permission simulator, password policies, and **IAM User Access Matrix CSV export**.
- **Security & Cryptographic Audit**: SHA-256 hash-chained audit ledger, login lockout (5 attempts), RFC 6238 TOTP MFA with recovery codes, WebAuthn passkeys (monotonic counter replay protection), OIDC SSO secret masking, and CIDR IP allowlisting.
- **Outbound Webhooks**: SSRF-safe URL validation, HMAC-SHA256 payload signing, one-time **signing secret rotation**, live test ping, and endpoints CSV export.
- **App Modules & SaaS Admin**: Per-tenant module installation/enablement/configuration, dependency graph protection, tenant provisioning, ZIP/JSON export snapshots, and suspension controls.

</details>

<details>
<summary><strong>Finance, Billing & Accounting</strong></summary>

- **Double-Entry Accounting**: Chart of accounts, balanced journal entries, fiscal period locks, FX currency rates, department budgets & variance analysis, trial balance / cash flow reports, and CSV exports.
- **Invoicing & AR Dunning**: Customer invoices, supplier bills, credit/debit reversal notes, draft cancellation guards (`INVALID_INVOICE_STATE`), single & batch overdue AR dunning reminders, printable HTML, and filtered CSV export.
- **Recurring Subscriptions & Expenses**: Automated MRR calculation, cycle billing, pause/cancel guards, expense claim approvals posting directly to GL, and filtered CSV exports.

</details>

<details>
<summary><strong>Commerce, Supply Chain & Manufacturing</strong></summary>

- **CRM, Sales & POS**: Weighted CRM pipeline forecast, 1-click lead-to-quotation conversion, Sales Orders with stock reservations & partial/full delivery, reservation-releasing cancellation, POS shift open/close with Z-Report variance CSV, and eCommerce storefront checkout.
- **Inventory, Purchasing & Manufacturing**: Multi-warehouse stock quants, atomic inter-warehouse transfers, lot/serial number traceability, customer/volume price lists, Purchase Orders with partial receipts & cancellation guards, and BOM/Work Order MRP shortage computation + cancellation/export.
- **Website CMS & Email Marketing**: Page/blog publish-unpublish workflows, GDPR/consent tracking, campaign dispatch, and audience CSV exports.

</details>

<details>
<summary><strong>Workforce, Projects, Documents & Industry Verticals</strong></summary>

- **HR, Payroll, Projects & Helpdesk**: Employee onboarding, attendance, leave approvals, deterministic payroll runs with income tax/pension GL posting & bank disbursement CSV, kanban milestones & timesheets, and SLA-tracked helpdesk tickets.
- **Documents, Collaboration & Partner Portal**: Binary file vault (`pdf/png/csv/json/md`), version bumping on approval, filterable index CSV export, `#channel` team messaging with transcript CSV export, and self-service customer/vendor Partner Portal statements.
- **Industry Verticals**: **Healthcare EMR** (patients & clinical encounters), **Education LMS** (courses, enrollment duplicate guards & grading), and **NGO Grants** (restricted fund award caps & disbursements).
- **AI, Workflows, App Studio & Data Migration**: Governed AI assistant (`Approve` / `Reject` pending tool actions + audit CSV), AI workflow drafting with dry-run & idempotency, publish/unpublish lifecycle + execution logs CSV, No-Code Custom App Builder with dynamic schema-keyed CSV exports, and CSV Data Migration preview/deduplication/report exports.

</details>

---

## 🔒 Security & Engineering Guarantees

- **Financial Precision**: Zero floating-point math for money or quantities — `App\Core\Shared\Decimal` delegates all arithmetic and comparisons to `bcmath` at 6-decimal internal precision.
- **CSV Formula Neutralization**: Every streamed report uses `CsvExport::streamDownload()`, prefixing leading `=`, `+`, `-`, `@`, tab, and CR characters to neutralize spreadsheet formula injection attacks.
- **Multi-Tenant IDOR Protection**: Tenant & company scoping (`BelongsToTenant`, `BelongsToCompany`) enforces company membership per `X-Company-Id` header and blocks suspended tenants immediately.
- **Encrypted Credentials at Rest**: Webhook signing secrets, LLM API keys, OIDC secrets, and TOTP seeds are stored encrypted (`secret_encrypted` / `api_key_encrypted`) and omitted from API JSON responses.
- **Observability**: W3C `traceparent` + `X-Request-Id` header propagation, runtime diagnostics (`/api/v1/dashboard` health checks), and optional OTLP telemetry export.

---

## 📁 Repository Structure

```text
funa/
├── apps/
│   └── frontend/            # React 19 + TypeScript + Vite 6 + Tailwind v4 SPA & Playwright E2E
├── backend/                 # Laravel 12 Modular Monolith API, Domain Services & PHPUnit Suite
├── packages/
│   └── sdk/                 # @funaos/sdk Module Manifest & Extension Contracts
├── infrastructure/
│   ├── docker/              # PHP 8.4-FPM & Node 22 container definitions
│   └── nginx/               # Reverse proxy configuration (port 8080)
├── docs/                    # Architecture, PRD, API Spec, Security Model, Assets & Screenshots
├── scripts/                 # PostgreSQL/storage backup & restore scripts
├── .github/workflows/       # GitHub Actions CI (PostgreSQL 17 backend + Vitest/Vite frontend)
├── docker-compose.yml       # Local Docker Dev Stack (Nginx, Backend, Worker, Vite, Postgres 17, Redis, Meilisearch)
└── docker-compose.prod.yml  # Hardened Production Stack (Static Nginx SPA, PHP 8.4 OPcache, Worker, Scheduler, MinIO)
```

---

## 🚀 Quick Start

### Option 1A: Production Stack (`docker-compose.prod.yml`)

1. **Configure production secrets**:
   ```bash
   cp .env.production.example .env
   ```
2. **Build & boot hardened containers** (`nginx` static SPA, `backend` PHP 8.4-FPM OPcache, `worker`, `scheduler`, `postgres`, `redis`, `meilisearch`, `minio`):
   ```bash
   docker compose --env-file .env -f docker-compose.prod.yml up -d --build
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan migrate --force
   docker compose --env-file .env -f docker-compose.prod.yml exec backend php artisan db:seed --class=CorePlatformSeeder
   ```
3. **Verify health endpoints**: `http://localhost:8080/healthz` and `http://localhost:8080/api/v1/system/health`.

### Option 1B: Docker Compose Dev Stack (`docker-compose.yml`)

1. **Configure environment**:
   ```bash
   cp .env.example .env
   ```
2. **Boot dev containers** (`nginx`, `backend`, `worker`, `frontend`, `postgres`, `redis`, `meilisearch`):
   ```bash
   docker compose up -d --build
   ```
3. **Run migrations & seed initial workspace**:
   ```bash
   docker compose exec backend php artisan migrate --seed
   ```
4. **Access FunaOS**:
   - **Web App**: `http://localhost:8080` *(Vite dev server on `http://localhost:5173`)*
   - **REST API v1**: `http://localhost:8080/api/v1`

---

### Option 2: Local Development (SQLite / Postgres without Docker)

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
> Requires **Node.js >= 20** (`22` used in CI).

```bash
cd apps/frontend
npm install
npm run dev
```

> **Custom backend port**: Set `VITE_API_PROXY_TARGET=http://127.0.0.1:18000` before `npm run dev` to proxy `/api` to a custom Laravel port.

### Default Demo Accounts

| Account | Email | Password | Access |
| :--- | :--- | :--- | :--- |
| **Super Admin** | `admin@funaos.local` | `Admin@123456` | Full platform & multi-company access |
| **Compliance Auditor** | `analyst@funaos.local` | `Analyst@123456` | Read-only audit & security verification |

---

## 🧪 Testing & CI/CD

Automated CI runs via [`.github/workflows/ci.yml`](.github/workflows/ci.yml) against live **PostgreSQL 17 (PHP 8.4)** and **Node 22**:

| Suite | Command | Latest Verified Status |
| :--- | :--- | :--- |
| **Backend Unit & Feature (`backend/`)** | `php artisan test` | **131 passed (1,677 assertions)** in `248.79s` (`pint` clean) |
| **Frontend & SDK Vitest (`apps/frontend/`)** | `npm test` | **84 passed** across 3 files (`20.87s`, **42 pages + `@funaos/sdk`**) |
| **TypeScript & Production Bundle (`apps/frontend/`)** | `npm run build` | `tsc -b && vite build` — **2,242 modules** cleanly in `6.75s` |
| **Playwright E2E (`apps/frontend/e2e/`)** | `npx playwright test` | **6 passed (2.0m)** live Chrome workflows including BI grouped analytics, Website CMS `/site` & `/site/:slug`, System Diagnostics, Accounting `?create=1` & Batch Depreciation, AI Drawer, Keyboard Shortcuts, Recents dock, Spotlight `Cmd+K`, Order-to-Cash & all 40 authenticated Chrome routes |

---

## 📚 Documentation Index

| Document | Focus |
| :--- | :--- |
| [Project Vision](docs/PROJECT_VISION.md) | Product thesis, multi-tenant strategy & scope |
| [Product Requirements (PRD)](docs/PRD.md) | Complete module & functional requirements |
| [System Architecture](docs/ARCHITECTURE.md) | Modular monolith boundaries & tenancy model |
| [Database Design](docs/DATABASE_DESIGN.md) | Schema, constraints, foreign keys & indexes |
| [Module Architecture](docs/MODULES.md) | Manifest contracts & safe lifecycle policies |
| [API Specification](docs/API_SPECIFICATION.md) | Full v1 endpoints, filters, exports & domain error codes |
| [Security & Threat Model](docs/SECURITY.md) | Auth, MFA, WebAuthn, formula CSV sanitization & audit chains |
| [Testing Strategy](docs/TESTING_STRATEGY.md) | PHPUnit, Vitest & Playwright verification matrix |
| [Implementation Status](docs/IMPLEMENTATION_STATUS.md) | Phase 1–66 (Waves A–D, Billing/Depreciation Schedulers & GL Exports) delivery & verification log |
| [Deployment & Backup](docs/DEPLOYMENT_AND_BACKUP.md) | Container deployment & backup/restore scripts |
| [Developer SDK](docs/DEVELOPER_SDK.md) | Authoring modular extensions with `@funaos/sdk` |
| [User Guide](docs/USER_GUIDE.md) | Operator workflows across FunaOS workspaces |
| [Development Roadmap](docs/ROADMAP.md) & [Architecture Decisions](docs/DECISIONS.md) | Milestones & ADRs |

---

## 📄 License

Distributed under the **MIT License**.
