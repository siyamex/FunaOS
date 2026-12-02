# FunaOS — Module Architecture & Registry

## 1. Module Contract (`ModuleInterface`)

Every FunaOS application (including core system modules and future Phase 2–7 modules) implements `App\Core\ModuleEngine\Contracts\ModuleInterface`:

- `slug(): string` — Unique machine identifier (e.g., `core`, `crm`, `accounting`).
- `manifest(): ModuleManifest` — Typed DTO containing:
  - `slug`, `name`, `version`, `category`, `description`, `icon`, `isCore`
  - `dependencies`: list of required module slugs & semver constraints
  - `permissions`: list of `PermissionDefinition` (`key`, `resource`, `action`, `description`, `scopes`)
  - `navigation`: list of `NavigationItem` (`label`, `path`, `icon`, `permission`, `group`, `order`)
  - `settingsSchema`: typed settings definitions with defaults
  - `searchProviders`: class names implementing `SearchProviderInterface`
  - `changelog`: versioned release notes
- Lifecycle hooks:
  - `onInstall(Tenant $tenant): void`
  - `onEnable(Tenant $tenant): void`
  - `onDisable(Tenant $tenant): void`
  - `onUninstall(Tenant $tenant, UninstallPolicy $policy): void` (`retain_data` or `export_and_purge`)

## 2. Dependency Resolution Rules

1. **Install/Enable**: Topological check ensures all dependencies are installed and enabled before enabling a target module; circular dependencies are rejected at registration time.
2. **Disable/Uninstall**: Blocked if any currently enabled (or installed) module lists this module in its `dependencies`.
3. **Core Protection**: Modules with `isCore = true` (`core-platform`, `core-iam`, `core-audit`) cannot be disabled or uninstalled.
4. **Data Preservation**: Uninstalling defaults to `retain_data`, keeping domain tables intact and switching status to `uninstalled_retained`. Purging requires explicit confirmation and generates an export archive/snapshot metadata record first.

## 3. Planned Module Catalog

| Slug | Phase | Category | Dependencies | Status |
|---|---|---|---|---|
| `core-platform` | 1 | System | — | Active (Core) |
| `core-iam` | 1 | Security | `core-platform` | Active (Core) |
| `core-audit` | 1 | Compliance | `core-platform` | Active (Core) |
| `webhooks` | 1 | Integrations | `core-platform` | Installable (Optional) |
| `contacts` | 2 | Master Data | `core-platform` | Active (Phase 2) |
| `products` | 2 | Master Data | `core-platform` | Active (Phase 2) |
| `crm` | 2 | Sales & Growth | `core-platform`, `contacts` | Active (Phase 2) |
| `inventory` | 2 | Supply Chain | `products` | Active (Phase 2) |
| `sales` | 2 | Sales & Growth | `contacts`, `products`, `inventory` | Active (Phase 2) |
| `purchase` | 2 | Supply Chain | `contacts`, `products`, `inventory` | Active (Phase 2) |
| `accounting` | 3 | Finance | `core-platform` | Active (Phase 3) |
| `invoicing` | 2/3 | Finance | `contacts`, `products`, `accounting` | Active (Phase 2/3) |
| `hr` | 4 | Workforce | `core-platform` | Active (Phase 4) |
| `payroll` | 4 | Workforce | `hr`, `accounting` | Active (Phase 4) |
| `projects` | 5 | Operations | `core-platform` | Active (Phase 5) |
| `helpdesk` | 5 | Support | `core-platform` | Active (Phase 5) |
| `pos` | 5 | Retail | `inventory`, `invoicing`, `accounting` | Active (Phase 5) |
| `manufacturing` | 5 | Operations | `products`, `inventory` | Active (Phase 5) |
| `documents` | 5 | Productivity | `core-platform` | Active (Phase 5) |
| `ai-assistant` | 6 | Intelligence | `core-platform`, `core-iam` | Active (Phase 6) |
| `workflow` | 6 | Automation | `core-platform` | Active (Phase 6) |
| `app-builder` | 6 | Platform Studio | `core-platform` | Active (Phase 6) |
| `reports` | 6 | Analytics | `core-platform` | Active (Phase 6) |
| `marketplace` | 7 | Ecosystem | `core-platform` | Active (Phase 7) |
| `saas` | 7 | Ecosystem | `core-platform` | Active (Phase 7) |
| `website` | 5/6 | Digital Presence | `core-platform` | Active |
| `ecommerce` | 5/6 | Digital Presence | `contacts`, `products`, `inventory`, `sales`, `invoicing`, `accounting` | Active |
| `data-import` | 6 | Administration | `core-platform`, `contacts`, `products` | Active |
| `expenses` | 5/6 | Finance | `core-platform`, `accounting` | Active |
| `fleet` | 5/6 | Operations | `core-platform` | Active |
| `marketing` | 10 | Sales & Growth | `core-platform` | Active (Phase 10) |
| `assets` | 10 | Operations | `core-platform` | Active (Phase 10) |
| `collaboration` | 10 | Productivity | `core-platform` | Active (Phase 10) |
| `portal` | 10 | Ecosystem | `contacts`, `sales`, `purchase`, `invoicing` | Active (Phase 10) |
| `healthcare` | 11 | Industry Verticals | `core-platform` | Active (Verticals) |
| `education` | 11 | Industry Verticals | `core-platform` | Active (Verticals) |
| `grants` | 11 | Industry Verticals | `core-platform` | Active (Verticals) |
