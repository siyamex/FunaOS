# FunaOS — Database Design

## 1. Database Strategy

- **Engine**: PostgreSQL 17 (primary production); SQLite `:memory:` supported strictly for fast isolated unit/feature CI tests where no Postgres-specific syntax blocks compatibility, alongside Postgres integration CI.
- **Monetary & Decimal Precision**: All financial/quantity columns use `DECIMAL(20,6)` / `NUMERIC(20,6)` paired with `bcmath` arithmetic in PHP — **never IEEE-754 floats**.
- **Primary Keys**: UUIDv7 / ULID or BigInteger? We use **ULID/UUID string primary keys** for tenant-scoped business entities (safe for offline POS sync, distributed IDs, non-enumerable API URLs) or `bigIncrements` for high-frequency internal join/log tables, with explicit foreign keys and composite indexes `(tenant_id, company_id, ...)`.
- **Soft Deletes & Auditability**: Business entities use `deleted_at` where reversible; posted accounting entries and `audit_logs` **forbid** hard deletes and silent updates.

## 2. Phase 1 Core Entity-Relationship Diagram

```mermaid
erDiagram
    tenants ||--o{ companies : owns
    tenants ||--o{ users : contains
    companies ||--o{ departments : has
    companies ||--o{ company_user : memberships
    users ||--o{ company_user : memberships
    tenants ||--o{ roles : defines
    roles ||--o{ role_permissions : grants
    permissions ||--o{ role_permissions : mapped_to
    users ||--o{ user_role_assignments : assigned
    companies ||--o{ user_role_assignments : scoped_to
    users ||--o{ user_permission_overrides : overrides
    tenants ||--o{ tenant_modules : installs
    modules ||--o{ tenant_modules : instances
    tenants ||--o{ audit_logs : records
    users ||--o{ notifications : receives
    tenants ||--o{ settings : configures
```

## 3. Core Tables Specification

### `tenants`
- `id` (uuid PK), `name`, `slug` (unique), `status` (`active`, `suspended`, `trial`), `plan`, `isolation_mode` (`shared_db`, `db_per_tenant`), `settings` (jsonb), `created_at`, `updated_at`.

### `companies`
- `id` (uuid PK), `tenant_id` (FK -> tenants), `parent_company_id` (nullable self-FK for subsidiaries), `name`, `legal_name`, `code`, `tax_id`, `currency_code` (`USD`, `MVR`, etc.), `locale` (`en`), `timezone` (`UTC`), `fiscal_year_start_month` (smallint), `country_code` (char 2), `is_active` (bool), `branding` (jsonb), `created_at`, `updated_at`, `deleted_at`.
- Indexes: `(tenant_id, code)` unique, `(tenant_id, is_active)`.

### `departments`
- `id` (uuid PK), `tenant_id` (FK), `company_id` (FK), `parent_id` (nullable self-FK), `name`, `code`, `manager_user_id` (nullable FK), `created_at`, `updated_at`.

### `users`
- `id` (uuid PK), `tenant_id` (FK), `name`, `email`, `password` (Argon2id), `default_company_id` (nullable FK), `locale`, `timezone`, `status` (`active`, `locked`, `invited`, `disabled`), `mfa_enabled` (bool), `mfa_secret` (encrypted text), `mfa_recovery_codes` (encrypted json), `failed_login_attempts` (int), `locked_until` (timestamp), `last_login_at`, `last_login_ip`, `created_at`, `updated_at`, `deleted_at`.
- Unique: `(tenant_id, email)`.

### `company_user`
- `id` (bigIncrements PK), `company_id` (FK), `user_id` (FK), `department_id` (nullable FK), `is_default` (bool), `joined_at`, `created_at`, `updated_at`.
- Unique: `(company_id, user_id)`.

### `permissions` & `roles` & `user_role_assignments` & `user_permission_overrides`
- `permissions`: `id` (bigIncrements), `module_slug`, `key` (unique, e.g. `core.users.view`), `resource`, `action`, `description`, `available_scopes` (jsonb: `["own","department","company","all"]`).
- `roles`: `id` (uuid), `tenant_id` (FK), `parent_role_id` (nullable self-FK for inheritance), `slug`, `name`, `description`, `is_system` (bool).
- `role_permissions`: `role_id` (FK), `permission_id` (FK), `scope` (`own`|`department`|`company`|`all`), `field_rules` (jsonb: `{"hidden": [], "readonly": []}`).
- `user_role_assignments`: `id`, `user_id` (FK), `role_id` (FK), `company_id` (nullable FK -> null means tenant-wide).
- `user_permission_overrides`: `id`, `user_id` (FK), `company_id` (nullable FK), `permission_id` (FK), `effect` (`allow`|`deny`), `scope`, `field_rules` (jsonb), `reason`.

### `modules` & `tenant_modules`
- `modules`: `slug` (PK string), `name`, `version`, `category`, `description`, `is_core` (bool), `dependencies` (jsonb), `manifest` (jsonb), `changelog` (jsonb), `created_at`, `updated_at`.
- `tenant_modules`: `id` (uuid), `tenant_id` (FK), `module_slug` (FK -> modules.slug), `status` (`installed_disabled`, `enabled`, `uninstalled_retained`), `installed_version`, `config` (jsonb), `installed_at`, `enabled_at`, `disabled_at`, `uninstalled_at`, `installed_by` (FK).
- Unique: `(tenant_id, module_slug)`.

### `audit_logs`
- `id` (bigIncrements PK), `tenant_id` (uuid indexed), `company_id` (nullable uuid indexed), `actor_id` (nullable uuid indexed), `actor_email`, `event` (e.g. `auth.login.success`, `module.installed`, `iam.role.updated`), `auditable_type`, `auditable_id`, `old_values` (jsonb), `new_values` (jsonb), `metadata` (jsonb), `ip_address`, `user_agent`, `prev_hash` (char 64), `record_hash` (char 64), `created_at` (timestamp).
- Strictly append-only at the application/service layer.

### `notifications`, `settings`, `login_histories`, `personal_access_tokens`
- Standard Laravel Sanctum `personal_access_tokens` (with `abilities`, `company_id` metadata).
- `notifications`: `id` (uuid), `tenant_id`, `company_id`, `user_id`, `type`, `severity` (`info`|`success`|`warning`|`critical`), `title`, `body`, `action_url`, `data` (jsonb), `read_at`, `created_at`.
- `settings`: `id` (bigIncrements), `tenant_id`, `company_id` (nullable), `user_id` (nullable), `group`, `key`, `value` (jsonb), `is_encrypted` (bool), `updated_by`, `created_at`, `updated_at`.
- `login_histories`: `id`, `tenant_id`, `user_id`, `email`, `status` (`success`|`failed`|`locked`|`mfa_required`), `ip_address`, `user_agent`, `failure_reason`, `created_at`.
