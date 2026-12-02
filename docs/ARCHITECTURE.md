# FunaOS — System Architecture

## 1. Architectural Pattern: Modular Monolith with Strict Boundaries

FunaOS is structured as a **Laravel 12 Modular Monolith** paired with a **React 19 + TypeScript + Vite SPA**. Rather than introducing premature microservice network overhead, each domain lives in an isolated module boundary (`backend/app/Modules/<Module>` or `modules/<name>`) communicating through:

1. **Domain Contracts** (PHP Interfaces in `App\Core\Contracts` / `App\Shared\Contracts`)
2. **Typed Domain Events** (Laravel Event Dispatcher + Queue Workers for async side effects)
3. **Explicit Module Manifests** (`ModuleInterface` + `module.json`)

This preserves ACID database transactions across tightly coupled workflows (e.g., Sales Order -> Stock Reservation -> Accounting Journal Posting) while keeping modules cleanly extractable later.

## 2. High-Level Topology

```text
+-------------------------------------------------------------------+
|                        Nginx Reverse Proxy                        |
+------------------------+------------------------------------------+
                         |
         +---------------+---------------+
         v                               v
+-------------------+         +---------------------+
| React + Vite SPA  |         | Laravel 12 API      |
| (apps/frontend)   | ------> | (PHP 8.4-FPM)       |
| TS + Tailwind +   |  JSON   | /api/v1/*           |
| TanStack Query    |  REST   +---+------+------+---+
+-------------------+             |      |      |
                                  v      v      v
                       +----------+  +---+--+ +-+------------+
                       |PostgreSQL|  |Redis | | Meilisearch  |
                       |   17     |  |Queue/| | Universal    |
                       |Primary DB|  |Cache | | Search Index |
                       +----------+  +------+ +--------------+
                                         ^
                                         |
                               +---------+---------+
                               | Laravel Horizon / |
                               | Queue Workers     |
                               +-------------------+
```

## 3. Core Platform Engine (`backend/app/Core`)

| Subsystem | Responsibility |
|---|---|
| `Tenancy` | Resolves active `Tenant` and `Company` per request (`CompanyContext`), applies query scoping, prevents cross-tenant/cross-company leakage. |
| `ModuleEngine` | Discovers modules, resolves topological dependencies, runs install/enable/disable/upgrade/safe-uninstall lifecycle, registers routes/permissions/nav/search providers. |
| `IAM` | Sanctum token + session auth, MFA (TOTP), RBAC roles + ABAC overrides + record/field permissions + `PermissionSimulator`. |
| `Audit` | Immutable, hash-chained `audit_logs` service listening to model/domain/auth/admin events. |
| `Search` | `SearchRegistry` aggregating permission-filtered providers across installed modules (DB/Meilisearch backend). |
| `Settings` | Hierarchical typed key-value configuration (`system` / `tenant` / `company` / `user`) with encrypted secret support. |
| `Notifications` | Multi-channel notification dispatcher (database/in-app, mail, webhook) with user preference rules. |
| `Health` | Runtime diagnostics for DB, cache, queue, storage, and registered modules. |

## 4. Request Lifecycle & Context Enforcement

1. **Request enters `/api/v1/...`**
2. `Authenticate` (Sanctum bearer token or stateful SPA cookie) resolves `User`.
3. `ResolveTenantAndCompany` middleware resolves active `Tenant` and `Company` (via `X-Company-Id` header or user's `default_company_id`), verifies user membership in that company (`company_user` pivot), and binds `CompanyContext` into the Laravel container.
4. `CheckPermission` / Laravel Policy verifies `module.resource.action` permission + record scope (`own`, `department`, `company`, `all`) for that specific company.
5. Domain Service executes inside `DB::transaction(...)`, emits domain events, and writes hash-chained `AuditLog` entries.

## 5. Frontend Architecture (`apps/frontend`)

- **Feature-based modular UI**: `src/core/` (app shell, auth, command palette, search, settings, IAM, module manager, audit) + `src/modules/<slug>/` dynamically mounted from `/api/v1/bootstrap` navigation & permissions.
- **Design System**: Consistent tokens (neutral slate surface palette, crisp borders, high-contrast typography, RTL readiness via logical CSS properties `ms-*`/`me-*`/`ps-*`/`pe-*`), Radix UI + Tailwind primitives (`Button`, `Input`, `Badge`, `Dialog`, `Sheet`, `DataTable`, `Tabs`, `Toast`).
- **State Separation**:
  - Server state: TanStack Query (cache invalidation scoped by `companyId`)
  - UI/Session shell state: Zustand (`sidebarCollapsed`, `activeCompanyId`, `commandPaletteOpen`, `theme`)
  - Forms: React Hook Form + Zod schemas matching API validation contracts
