# FunaOS — API Specification (v1)

## 1. Conventions

- **Base Path**: `/api/v1`
- **Format**: `application/json` (UTF-8)
- **Authentication**: `Authorization: Bearer <sanctum_token>` (or stateful SPA cookie via Sanctum)
- **Company Scoping Header**: `X-Company-Id: <company_uuid>` (defaults to user's `default_company_id`; validated against `company_user` membership on every request)
- **Standard Envelope**:
  - Success: `{ "data": ..., "meta": { ... } }`
  - Error: `{ "error": { "code": "...", "message": "...", "details": { ... } } }`
- **Rate Limiting**: Named limiters (`auth` strict 10/min per IP+email, `api` 120/min per user/token).

## 2. Phase 1 Endpoints

### Authentication (`/api/v1/auth`)
- `POST /auth/login` — Authenticate with email/password (+ optional `mfa_code`), issues Sanctum token & records `login_histories` + `audit_logs`.
- `POST /auth/logout` — Revoke current token.
- `GET /auth/me` — Current user, active company, accessible companies, effective permissions, and pinned/available navigation.
- `POST /auth/mfa/setup` — Generate TOTP secret + otpauth URI + recovery codes.
- `POST /auth/mfa/confirm` — Verify TOTP code and enable MFA.
- `POST /auth/mfa/disable` — Verify current password + TOTP/recovery code to disable MFA.
- `GET /auth/tokens` / `POST /auth/tokens` / `DELETE /auth/tokens/{id}` — Personal/service API token management.

### Bootstrap & Universal UX (`/api/v1`)
- `GET /bootstrap` — Single fast payload for SPA shell: active tenant/company, user profile, accessible companies, enabled modules navigation, unread notification count, and effective permission keys.
- `GET /search?q=...&limit=20` — Universal permission-filtered search across registered `SearchProvider`s.
- `GET /dashboard` — Role-aware dashboard metrics, recent activity, and permission-gated live `business_kpis` (net profit, receivables due, CRM pipeline value, subscription MRR, open tickets, low-stock count) from live database state.
- `GET /health` — Public minimal liveness (`{ "status": "ok" }`); `GET /system/health` (permission `core.system.health`) returns DB, cache, queue, storage, PHP/Laravel versions, and module health.

### Multi-Company & Organization (`/api/v1/companies`, `/api/v1/departments`)
- `GET /companies` — List companies accessible to user (or all tenant companies for tenant admins).
- `POST /companies` — Create company (`core.companies.create`).
- `PATCH /companies/{id}` — Update company settings/branding/locale (`core.companies.update`).
- `POST /companies/{id}/switch` — Switch active default company (membership validated).
- `GET /departments` / `POST /departments` / `PATCH /departments/{id}` / `DELETE /departments/{id}`

### IAM (`/api/v1/iam`)
- `GET /iam/users` / `POST /iam/users` / `GET /iam/users/{id}` / `PATCH /iam/users/{id}`
- `POST /iam/users/{id}/roles` — Assign roles scoped to company or tenant.
- `POST /iam/users/{id}/overrides` — Set explicit allow/deny or field-level overrides.
- `GET /iam/roles` / `POST /iam/roles` / `PATCH /iam/roles/{id}` / `DELETE /iam/roles/{id}`
- `GET /iam/permissions` — Catalog of all permissions registered by installed modules.
- `POST /iam/simulate` — **Permission Simulator**: accepts `{ user_id, company_id }`, returns exact resolved permissions, inheritance sources, overrides, record scopes, field rules, and accessible navigation items.

### Module Management Engine (`/api/v1/modules`)
- `GET /modules` — List catalog + tenant installation status + dependency graph + health.
- `GET /modules/{slug}` — Detailed manifest, permissions, settings schema, changelog, dependents.
- `POST /modules/{slug}/install` — Dependency check + install + run `onInstall`.
- `POST /modules/{slug}/enable` — Dependency check + enable.
- `POST /modules/{slug}/disable` — Dependent check + disable.
- `PATCH /modules/{slug}/configure` — Validate against `settingsSchema` & persist module config.
- `POST /modules/{slug}/uninstall` — Require explicit `policy` (`retain_data` | `export_and_purge`) and `confirmation` string when purging.

### Audit Logs, Notifications & Settings (`/api/v1`)
- `GET /audit-logs` — Filterable, paginated tamper-evident audit trail + `GET /audit-logs/verify` integrity chain verification endpoint.
- `GET /notifications` / `POST /notifications/{id}/read` / `POST /notifications/read-all`
- `GET /settings` / `PUT /settings` — Read/update hierarchical settings (`company`, `tenant`, `user`).

## 3. Enterprise Auth, Exports, Multi-Currency & Phase 10 Modules (`/api/v1`)

- **OIDC SSO & WebAuthn**:
  - `GET /auth/sso/{id}/redirect` — Generates state nonce & IdP authorization URL using discovery metadata.
  - `POST /auth/sso/{id}/callback` — Verifies state, exchanges authorization code, resolves/provisions user, and issues Sanctum token.
  - `POST /auth/passkeys/challenge` — Generates WebAuthn challenge + RP metadata for registered credentials.
- **Financial & Document Exports**:
  - `POST /accounting/currency-rates` — Upsert multi-currency exchange rates (`AccountingService::convertCurrency` + Cash Flow in `/accounting/overview`).
  - `GET /invoicing/invoices/{id}/print` / `GET /payroll/runs/{id}/print` — Escaped HTML printable invoice and payslip exports.
  - `POST /documents/upload` / `GET /documents/{id}/download` — Multipart binary file upload and authenticated stream download.
- **Marketing (`/api/v1/marketing`)**: `GET /overview`, `POST /lists`, `POST /lists/{listId}/subscribers`, `POST /subscribers/{subscriberId}/unsubscribe`, `POST /campaigns`.
- **Enterprise Assets (`/api/v1/assets`)**: `GET /`, `POST /`, `PATCH /{id}/status`.
- **Collaboration (`/api/v1/collaboration`)**: `GET /channels`, `POST /channels`, `POST /channels/{channelId}/messages`, `GET /comments`, `POST /comments`.
- **Partner Portal (`/api/v1/portal`)**: `GET /summary?contact_id=...`.

## 4. Industry Verticals (`/api/v1`)

- **Healthcare EMR (`/api/v1/healthcare`)**: `GET /overview`, `POST /patients`, `POST /encounters`, `PATCH /encounters/{id}`.
- **Education & Campus LMS (`/api/v1/education`)**: `GET /overview`, `POST /courses`, `POST /courses/{courseId}/enrollments`, `PATCH /enrollments/{enrollmentId}`.
- **NGO Grants & Fund Accounting (`/api/v1/grants`)**: `GET /overview`, `POST /programs`, `POST /programs/{programId}/disbursements` (enforces `GRANT_FUNDS_EXCEEDED` on restricted funds via row locks + BCmath).
- **SaaS Governance (`/api/v1/saas`)**: `PATCH /tenants/{tenantId}/status` (suspend/activate with self-lockout guard), `GET /tenants/{tenantId}/export` (structured portability JSON bundle excluding credential secrets).
- **Budgets, Security Telemetry & Scheduler**:
  - `POST /accounting/budgets` — Create GL account budgets with live BCmath variance (`actual_amount`, `variance_amount`, `utilization_percent`) in `GET /accounting/overview`.
  - `GET /audit-logs/export` — Formula-sanitized CSV audit export; `GET /iam/login-history` — Login history & failed attempts telemetry.
  - `php artisan funaos:run-alerts` — Hourly scheduled command dispatching deduplicated notifications for overdue invoices, low stock, expiring HR contracts, and Helpdesk SLA breaches.
- **Recurring Subscriptions (`/api/v1/sales/subscriptions`)**: `GET /`, `POST /`, `PATCH /{id}/status`, `POST /{id}/bill` (BCmath MRR calculation, recurring invoice generation, cycle date rollover, and paused/cancelled guard).
- **Inter-Warehouse Transfers & IP Restrictions**:
  - `POST /inventory/transfer` — Atomic inter-warehouse `transfer_out` + `transfer_in` stock moves with BCmath insufficient-stock rollback.
  - Tenant setting `security.allowed_ips` enforced via CIDR/IP check during `POST /auth/login` (blocking with `403 IP_NOT_ALLOWED` + audit/login history).
- **Password Policy & WebAuthn Verification**:
  - `POST /auth/password` — Self-service password rotation checked against tenant `security.password_policy` (`PASSWORD_POLICY_VIOLATION`) with optional revocation of other Sanctum tokens.
  - `POST /auth/passkeys/verify` — Single-use WebAuthn challenge verification with monotonic `sign_count` anti-replay protection (`PASSKEY_REPLAY_DETECTED`).
- **Price Lists & BI Server CSV Export**:
  - `GET /products/price-lists`, `POST /products/price-lists`, `GET /products/resolve-price` — Customer-specific and tiered volume pricing resolved automatically in `POST /sales/orders`.
  - `POST /reports/export` — Server-side permission-filtered & formula-sanitized CSV download across BI sources.
- **AR/AP Aging, Inventory Valuation & Quote Acceptance**:
  - `GET /accounting/overview` (`aging.receivables`, `aging.payables`) and BI sources `ar_aging`, `ap_aging`, `inventory_valuation`.
  - `POST /sales/orders/{id}/revise` (increments quotation `version`) and `POST /sales/orders/{id}/accept` (electronic acceptance + stock reservation).
- **Bank Statement Auto-Match, Physical Cycle Count & Reorder Replenishment**:
  - `POST /accounting/bank-statements/import` (bulk CSV or structured row import with optional automatic reconciliation) and `POST /accounting/bank-statements/auto-match` (deterministic signed-amount & reference matching against posted payments).
  - `POST /inventory/cycle-count` (reconciles counted physical quantities via atomic BCmath variance adjustments) and `POST /purchase/orders/from-reorder` (auto-generates draft Purchase Orders from low-stock reorder proposals).
- **Credit/Debit Note Reversals, Project Timesheet Billing & BOM Costing**:
  - `POST /invoicing/invoices/{id}/credit-note` (generates and optionally auto-posts linked `customer_credit_note` or `supplier_debit_note` reversals from posted invoices/bills).
  - `POST /projects/{projectId}/invoice` (converts billable project timesheet hours × hourly rate into customer invoices using BCmath).
  - `GET /manufacturing/overview` (`total_component_cost`, `unit_bom_cost` per BOM) and `POST /manufacturing/work-centers` (register manufacturing work centers).
- **CRM Opportunity Conversion & POS Z-Report Shift Reconciliation**:
  - `POST /crm/leads/{id}/convert-quote` (resolves or provisions customer contact, builds quotation lines via `SalesOrderService`, links `opportunity_id`, and records CRM activity).
  - `GET /pos/overview` & `POST /pos/shifts/{id}/close` (computes BCmath `z_report` cash/card sales totals, expected drawer cash, and cash drawer variance with double-close guard).
- **Sales Order RMA Return & HR Applicant Onboarding**:
  - `POST /sales/orders/{id}/return` (restores delivered storable quantities via `return_in` stock moves and auto-posts a linked `customer_credit_note` via `InvoiceService`).
  - `POST /hr/applicants/{applicantId}/hire` (atomically marks applicant `hired`, creates active `Employee` record, and blocks duplicate hiring with `APPLICANT_ALREADY_HIRED`).
- **Credit Limit Enforcement, Contact 360 Statement & Ticket Escalation**:
  - `GET /contacts/{id}/statement` (computes BCmath `open_receivable`, `open_payable`, `total_billed`, `total_paid`, `credit_limit`, and `available_credit` with linked orders/invoices/payments) + `CREDIT_LIMIT_EXCEEDED` guard in Sales order confirmation/acceptance.
  - `POST /helpdesk/tickets/{id}/escalate` (creates linked `ProjectTask`, transitions `new` tickets to `in_progress`, and logs an internal audit comment).
- **Supplier Purchase Return & Fleet Expense GL Bridge**:
  - `POST /purchase/orders/{id}/return` (deducts received stock via `return_out` inventory moves and auto-posts a linked `supplier_debit_note` via `InvoiceService`).
  - `GET /fleet/vehicles` (adds BCmath `total_maintenance_cost`) & `POST /fleet/vehicles/{vehicleId}/maintenance` (`post_to_ledger` boolean posts balanced `Dr Operating Expense 6000 / Cr Bank 1010` journal entry).
- **Payroll Bank Disbursement CSV & Portal Self-Service Tickets**:
  - `GET /payroll/runs/{id}/export` (streams formula-sanitized bank disbursement CSV via shared `CsvExport` helper and audits `payroll.run.exported`).
  - `GET /portal/summary` (includes BCmath `balance_summary.open_receivable` and `open_payable`) & `POST /portal/tickets` (allows partner self-service ticket creation linked to `contact_id`).
- **Product Catalog CSV/Lookup & Asset Relocation**:
  - `GET /products/export` (streams formula-sanitized product catalog CSV with BCmath `margin_percent`) & `GET /products/lookup?code=...` (resolves barcode/SKU with live inventory stock summary).
  - `PATCH /assets/{id}/status` (supports partial updates to `condition_status`, `location`, and `next_maintenance_date` with `assets.updated` audit log).
- **Expense Claim Rejection & Audited Document Search/Archive**:
  - `POST /expenses/claims/{id}/reject` (transitions `'submitted'` expense claims to `'rejected'` with `INVALID_EXPENSE_STATE` guard and `expenses.claim.rejected` audit trail).
  - `GET /documents?folder=&status=&q=` (server-side folder, status, and search filtering) with `documents.created`, `documents.uploaded`, and `documents.updated` audit trail entries.
- **Signed Webhook Ping & eCommerce Coupon Management**:
  - `POST /webhooks/{id}/test` (delivers `X-FunaOS-Event: webhooks.ping` + HMAC-SHA256 `X-FunaOS-Signature` with SSRF URL validation, recording `last_status_code` and `last_triggered_at`).
  - `POST /ecommerce/coupons/{id}/toggle` (activates/pauses promotional coupons with `ecommerce.coupon.toggled` audit trail).
- **Partial PO Receipts & Partial Sales Deliveries**:
  - `POST /purchase/orders/{id}/receive` (`lines[].line_id`, `lines[].receive_quantity`) supports split backorder receipts (`partially_received` -> `received`) with `OVER_RECEIPT_QUANTITY` guard.
  - `POST /sales/orders/{id}/deliver` (`lines[].line_id`, `lines[].deliver_quantity`) supports split backorder deliveries (`partially_delivered` -> `delivered`) with `OVER_DELIVERY_QUANTITY` guard.
- **Manufacturing MRP Availability & Overdue AR Dunning**:
  - `GET /manufacturing/orders/{id}/availability` evaluates real-time warehouse `StockQuant` balances against BOM component requirements with BCmath `shortage_qty` & `total_shortage_cost` (`overview()` also includes `mrp_ready` and `shortages_count`).
  - `POST /invoicing/invoices/{id}/remind` (with `INVOICE_NOT_OVERDUE` guard unless `force=true`) & `POST /invoicing/dunning` (batch overdue AR reminder dispatch with `NotificationService` alerts and `invoicing.dunning.sent` audit logs).
- **Inventory Ledger Export, Lot Traceability & Trial Balance CSV**:
  - `GET /inventory/moves/export` (optional `warehouse_id`, `product_id`, `move_type`, `lot_serial` filters; formula-sanitized CSV via `CsvExport` + `inventory.moves.exported` audit log) & `GET /inventory/trace?lot_serial=...` (returns multi-warehouse `StockQuant` balances + chronological `StockMove` chain).
  - `GET /accounting/trial-balance/export` (streams formula-sanitized Trial Balance CSV including BCmath `Net Balance` and `TOTAL` balance verification row + `accounting.trial_balance.exported` audit log).
- **HR Leave Rejection, Directory CSV & Project Timesheet Export**:
  - `POST /hr/leave/{id}/reject` (rejects pending leave requests without deducting balance, enforces `INVALID_LEAVE_STATE`, and logs `hr.leave.rejected`) & `GET /hr/employees/export` (formula-sanitized Employee Directory CSV via `CsvExport` + `hr.employees.exported` audit log).
  - `PATCH /projects/{projectId}/status` (transitions project lifecycle `active | on_hold | completed | cancelled` with `projects.project.status_updated` audit trail) & `GET /projects/{projectId}/timesheets/export` (streams formula-sanitized Project Timesheets CSV with BCmath billable values).
- **CRM Weighted Forecast, Pipeline Export & Helpdesk SLA Analytics**:
  - `GET /crm/board` (includes BCmath `forecast` summary: `open_value`, `weighted_forecast`, `won_value`) & `GET /crm/export` (streams formula-sanitized CRM pipeline CSV via `CsvExport` + `crm.leads.exported` audit log).
  - `GET /helpdesk/sla-summary` (computes open/resolved counts, `sla_breached_count`, BCmath `sla_compliance_percent`, and `avg_csat`; `/helpdesk/tickets` attaches `sla_breached`) & `GET /helpdesk/tickets/export` (streams formula-sanitized Helpdesk Tickets CSV + `helpdesk.tickets.exported` audit log).
- **NGO Grants Lifecycle Guard, Donor Report & Expenses CSV Export**:
  - `PATCH /grants/programs/{programId}/status` (`active | paused | closed`, enforcing `GRANT_NOT_ACTIVE` on closed/paused disbursements with `grants.program.status_updated` audit log) & `GET /grants/export` (streams formula-sanitized Donor Utilization CSV with BCmath percentages + `grants.programs.exported` audit log).
  - `GET /expenses/claims/export` (optional `status`, `category` filters; streams formula-sanitized Expense Claims CSV via `CsvExport` + `expenses.claims.exported` audit log).
- **Healthcare EMR Search/Export & Education Roster Export**:
  - `GET /healthcare/overview?q=` (tenant-scoped MRN/patient/complaint filter) & `GET /healthcare/encounters/export` (optional `status` filter; streams formula-sanitized Clinical Encounters CSV + `healthcare.encounter.updated` / `healthcare.encounters.exported` audit logs).
  - `POST /education/courses/{courseId}/enrollments` (enforces `STUDENT_ALREADY_ENROLLED` duplicate guard) & `GET /education/courses/{courseId}/roster/export` (streams formula-sanitized Course Roster & Grades CSV + `education.roster.exported` audit log).
- **POS Z-Report CSV & Marketing Audience Export**:
  - `GET /pos/shifts/{id}/export` (streams formula-sanitized POS shift receipts and Z-Report drawer variance summary CSV via `CsvExport` + `pos.shift.exported` audit log).
  - `POST /marketing/subscribers/{subscriberId}/unsubscribe` (audits `marketing.subscriber.unsubscribed`) & `GET /marketing/lists/{listId}/export` (optional `consented_only` filter; streams formula-sanitized audience CSV + `marketing.list.exported` audit log).
- **eCommerce Fulfillment / Export & Website CMS Unpublish**:
  - `PATCH /ecommerce/orders/{id}/status` (`paid | packed | shipped | delivered | cancelled` with `ecommerce.order.status_updated` audit log) & `GET /ecommerce/orders/export` (streams formula-sanitized Web Orders CSV via `CsvExport` + `ecommerce.orders.exported` audit log).
  - `POST /website/pages/{id}/unpublish` (reverts published CMS pages to `draft` with `website.page.unpublished` audit log; `publishPage` & `storePost` emit audit logs).
- **Fleet Vehicle Lifecycle / Export & No-Code App CSV Export**:
  - `PATCH /fleet/vehicles/{id}/status` (`active | maintenance | retired`, enforcing `VEHICLE_RETIRED` on retired maintenance attempts with `fleet.vehicle.status_updated` audit log) & `GET /fleet/vehicles/export` (streams formula-sanitized Fleet CSV with maintenance rollups + `fleet.vehicles.exported` audit log).
  - `GET /app-builder/apps/{appId}/export` (streams formula-sanitized CSV dynamically keyed to `fields_schema` labels + `app_builder.app.created`/`record.created`/`records.exported` audit logs).
- **Order Cancellation with Reservation Release & Sales/Purchase CSV Exports**:
  - `POST /sales/orders/{id}/cancel` (cancels uninvoiced quotes/orders and releases remaining `StockQuant.quantity_reserved` via `InventoryService::releaseReservation` + `sales.order.cancelled` audit log) & `GET /sales/orders/export` (streams formula-sanitized Sales Orders CSV).
  - `POST /purchase/orders/{id}/cancel` (cancels unreceived POs with `INVALID_PO_STATE` guard + `purchase.order.cancelled` audit log) & `GET /purchase/orders/export` (streams formula-sanitized Purchase Orders CSV).
- **Workflow Unpublish, Execution CSV Export & Data Import Report CSV Export**:
  - `POST /workflows/{id}/unpublish` (marks a published workflow back to draft + `workflow.unpublished` audit log) & `GET /workflows/{id}/executions/export` (streams formula-sanitized CSV of dry-run & live workflow execution logs + `workflow.executions.exported` audit log).
  - `GET /data-import/batches/{id}/export` (streams row-level `valid` / `duplicate` / `error` validation statuses, errors, and JSON payload CSV for a previewed or committed import batch + `data_import.batch.exported` audit log).
- **Manufacturing Order Cancellation / CSV Export & Enterprise Asset Register CSV Export**:
  - `POST /manufacturing/orders/{id}/cancel` (cancels planned/in-progress MOs with `INVALID_MO_STATE` guard + `manufacturing.order.cancelled` audit log) & `GET /manufacturing/orders/export` (streams formula-sanitized Manufacturing Orders CSV + `manufacturing.orders.exported` audit log).
  - `GET /assets?condition_status=&category=` & `GET /assets/export` (filters & streams formula-sanitized Enterprise Asset Register CSV + enforces `ASSET_RETIRED` guard on transitions back into maintenance).
- **Invoicing Draft Cancellation / CSV Export & Contacts Directory CSV Export**:
  - `POST /invoicing/invoices/{id}/cancel` (cancels draft invoices/bills with `INVALID_INVOICE_STATE` guard on posted documents + `invoicing.invoice.cancelled` audit log) & `GET /invoicing/invoices/export` (filters by `status`/`invoice_type` and streams formula-sanitized CSV + `invoicing.invoices.exported` audit log).
  - `GET /contacts/export` (supports `?role=customer|supplier` filter and streams formula-sanitized Partner Directory CSV + `contacts.exported` audit log).
- **Documents Knowledge Index CSV Export & Webhook Signing Secret Rotation / CSV Export**:
  - `GET /documents/export` (supports `?folder=`, `?status=`, `?q=` filters and streams formula-sanitized Knowledge Index CSV + `documents.exported` & `documents.downloaded` audit logs).
  - `POST /webhooks/{id}/rotate-secret` (rotates encrypted signing secret returning the new `signing_secret` once + `webhooks.endpoint.secret_rotated` audit log) & `GET /webhooks/export` (streams formula-sanitized Outbound Webhooks CSV + `webhooks.exported` audit log).
- **Team Collaboration Transcript CSV Export & Partner Portal Statement CSV Export**:
  - `GET /collaboration/channels/{channelId}/export` (streams formula-sanitized channel transcript CSV + `collaboration.channel.created`/`message.posted`/`channel.exported` audit logs).
  - `GET /portal/export` (accepts `?contact_id=` and streams unified formula-sanitized Partner Invoices, Orders & Tickets Statement CSV + `portal.statement.exported` audit log).
- **AI Action Rejection / Logs CSV Export & IAM User Access Matrix CSV Export**:
  - `POST /ai/actions/{id}/reject` (transitions pending approval previews to `rejected` with `INVALID_AI_ACTION_STATE` guard + `ai.action.rejected` audit log) & `GET /ai/logs/export` (supports `?status=` / `?risk_tier=` filters and streams formula-sanitized AI action audit CSV + `ai.logs.exported` audit log).
  - `GET /iam/users/export` (supports `?q=` search filter and streams formula-sanitized Tenant Identity, MFA, Company & Role Matrix CSV + `iam.users.exported` audit log).
- **Marketplace Package Uninstall / Catalog CSV & Secret-Masked Settings CSV**:
  - `POST /marketplace/{slug}/uninstall` (removes installed tenant package record with `PACKAGE_NOT_INSTALLED` guard + `marketplace.package.uninstalled` audit log) & `GET /marketplace/export` (streams formula-sanitized Catalog & Tenant Installation Status CSV + `marketplace.catalog.exported` audit log).
  - `GET /settings/export` (streams formula-sanitized hierarchical effective configuration CSV masking encrypted values as `[ENCRYPTED]` + `settings.exported` audit log).
- **Platform Admin CSV Exports, Website CMS Export & Reports Audit**:
  - `GET /companies/export` (streams formula-sanitized Companies & Departments CSV + `companies.exported` audit log), `GET /modules/export` (streams Module Registry CSV + `modules.registry.exported` audit log), and `GET /iam/roles/export` (streams RBAC Roles & Direct Permissions CSV + `iam.roles.exported` audit log).
  - `GET /website/export` (streams formula-sanitized Website Pages & Blog Posts CSV + `website.content.exported` audit log) + `reports.saved` and `reports.exported` audit events on `/reports` & `/reports/export`.
- **Notifications Audit Export**:
  - `GET /notifications/export` (streams user's notifications & deep-link URLs as formula-sanitized CSV + `notifications.exported` audit log).
