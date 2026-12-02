# FunaOS — Developer SDK & Module CLI Guide

## 1. Scaffolding a New Module with the Artisan CLI

Run from `backend/`:

```bash
php artisan funaos:make-module fleet-management --category=Operations
```

This generates `backend/app/Modules/FleetManagement/FleetManagementModule.php` implementing `App\Core\ModuleEngine\Contracts\ModuleInterface` with:
- Machine slug, version, and dependency declaration (`core-platform`)
- Scoped permissions (`fleet-management.records.view`, `fleet-management.records.manage`)
- Sidebar navigation registration
- Lifecycle hooks (`onInstall`, `onEnable`, `onDisable`, `onUninstall`)

Register the module in `App\Core\CoreServiceProvider::boot()` and run `php artisan test` or install it live from the Module Center.

## 2. TypeScript SDK (`@funaos/sdk`)

Located at `packages/sdk/src/index.ts`:

```ts
import { FunaClient } from '@funaos/sdk';

const client = new FunaClient({ baseUrl: 'http://localhost:8080/api/v1' });
await client.login('admin@funaos.local', 'Admin@123456');
const bootstrap = await client.getBootstrap();
```

## 3. Extension Contracts

- **Never modify core files** to customize business workflows: use `CustomApps` (schema-driven no-code models), `Workflows` (node-based event automation), `Webhooks` (HMAC-signed HTTP subscriptions), or isolated `ModuleInterface` classes.
- All financial calculations must use `App\Core\Shared\Decimal` (`bcmath`, scale 6).
- All tenant/company-owned Eloquent models must use `BelongsToTenant` and `BelongsToCompany`.
