<?php

use App\Core\Http\Controllers\AuditLogController;
use App\Core\Http\Controllers\AuthController;
use App\Core\Http\Controllers\BootstrapController;
use App\Core\Http\Controllers\CompanyController;
use App\Core\Http\Controllers\IamController;
use App\Core\Http\Controllers\ModuleController;
use App\Core\Http\Controllers\NotificationController;
use App\Core\Http\Controllers\SettingsController;
use App\Core\Http\Controllers\WebhookController;
use App\Core\IAM\Http\Controllers\EnterpriseAuthController;
use App\Core\Tenancy\Middleware\ResolveTenantAndCompany;
use App\Modules\Accounting\Http\Controllers\AccountingController;
use App\Modules\AiAssistant\Http\Controllers\AiController;
use App\Modules\AppBuilder\Http\Controllers\AppBuilderController;
use App\Modules\Assets\Http\Controllers\AssetsController;
use App\Modules\Collaboration\Http\Controllers\CollaborationController;
use App\Modules\Contacts\Http\Controllers\ContactsController;
use App\Modules\Crm\Http\Controllers\CrmController;
use App\Modules\DataImport\Http\Controllers\DataImportController;
use App\Modules\Documents\Http\Controllers\DocumentsController;
use App\Modules\Ecommerce\Http\Controllers\EcommerceController;
use App\Modules\Education\Http\Controllers\EducationController;
use App\Modules\Expenses\Http\Controllers\ExpensesController;
use App\Modules\Fleet\Http\Controllers\FleetController;
use App\Modules\Grants\Http\Controllers\GrantsController;
use App\Modules\Healthcare\Http\Controllers\HealthcareController;
use App\Modules\Helpdesk\Http\Controllers\HelpdeskController;
use App\Modules\Hr\Http\Controllers\HrController;
use App\Modules\Inventory\Http\Controllers\InventoryController;
use App\Modules\Invoicing\Http\Controllers\InvoicingController;
use App\Modules\Manufacturing\Http\Controllers\ManufacturingController;
use App\Modules\Marketing\Http\Controllers\MarketingController;
use App\Modules\Marketplace\Http\Controllers\MarketplaceController;
use App\Modules\Payroll\Http\Controllers\PayrollController;
use App\Modules\Portal\Http\Controllers\PortalController;
use App\Modules\Pos\Http\Controllers\PosController;
use App\Modules\Products\Http\Controllers\ProductsController;
use App\Modules\Projects\Http\Controllers\ProjectsController;
use App\Modules\Purchase\Http\Controllers\PurchaseController;
use App\Modules\Reports\Http\Controllers\ReportsController;
use App\Modules\Saas\Http\Controllers\SaasController;
use App\Modules\Sales\Http\Controllers\SalesController;
use App\Modules\Website\Http\Controllers\WebsiteController;
use App\Modules\Workflow\Http\Controllers\WorkflowController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', [BootstrapController::class, 'publicHealth']);
    Route::get('/website/public', [WebsiteController::class, 'publicIndex']);
    Route::get('/website/public/posts/{slug}', [WebsiteController::class, 'publicShowPost']);
    Route::get('/website/public/{slug}', [WebsiteController::class, 'publicShow']);

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:15,1');
        Route::get('/sso/{id}/redirect', [EnterpriseAuthController::class, 'ssoRedirect'])->middleware('throttle:30,1');
        Route::post('/sso/{id}/callback', [EnterpriseAuthController::class, 'ssoCallback'])->middleware('throttle:30,1');
    });

    Route::middleware(['auth:sanctum', ResolveTenantAndCompany::class])->group(function () {
        // Auth & Profile
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::post('/auth/mfa/setup', [AuthController::class, 'setupMfa']);
        Route::post('/auth/mfa/confirm', [AuthController::class, 'confirmMfa']);
        Route::post('/auth/mfa/disable', [AuthController::class, 'disableMfa']);
        Route::get('/auth/tokens', [AuthController::class, 'tokens']);
        Route::post('/auth/tokens', [AuthController::class, 'createToken']);
        Route::delete('/auth/tokens/{id}', [AuthController::class, 'revokeToken']);
        Route::post('/auth/password', [AuthController::class, 'changePassword']);
        Route::get('/auth/passkeys', [EnterpriseAuthController::class, 'listPasskeys']);
        Route::post('/auth/passkeys/challenge', [EnterpriseAuthController::class, 'passkeyChallenge']);
        Route::post('/auth/passkeys/verify', [EnterpriseAuthController::class, 'passkeyVerify']);
        Route::post('/auth/passkeys', [EnterpriseAuthController::class, 'registerPasskey']);
        Route::get('/iam/sso', [EnterpriseAuthController::class, 'listSso'])->middleware('permission:core.iam.view');
        Route::post('/iam/sso', [EnterpriseAuthController::class, 'storeSso'])->middleware('permission:core.iam.manage');

        // Core Shell Bootstrap, Dashboard, Universal Search & System Health
        Route::get('/bootstrap', [BootstrapController::class, 'bootstrap']);
        Route::get('/dashboard', [BootstrapController::class, 'dashboard'])->middleware('permission:core.dashboard.view');
        Route::get('/search', [BootstrapController::class, 'search']);
        Route::get('/system/health', [BootstrapController::class, 'systemHealth'])->middleware('permission:core.system.health');

        // Notifications
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/export', [NotificationController::class, 'exportCsv']);
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markRead']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);

        // Companies & Departments
        Route::get('/companies', [CompanyController::class, 'index'])->middleware('permission:core.companies.view');
        Route::get('/companies/export', [CompanyController::class, 'exportCsv'])->middleware('permission:core.companies.view');
        Route::post('/companies', [CompanyController::class, 'store'])->middleware('permission:core.companies.create');
        Route::patch('/companies/{id}', [CompanyController::class, 'update'])->middleware('permission:core.companies.update');
        Route::post('/companies/{id}/switch', [CompanyController::class, 'switchActive']);
        Route::get('/departments', [CompanyController::class, 'departments'])->middleware('permission:core.companies.view');
        Route::post('/departments', [CompanyController::class, 'storeDepartment'])->middleware('permission:core.companies.update');

        // IAM & Permission Simulator
        Route::prefix('iam')->group(function () {
            Route::get('/users', [IamController::class, 'users'])->middleware('permission:core.users.view');
            Route::get('/users/export', [IamController::class, 'exportUsersCsv'])->middleware('permission:core.users.view');
            Route::post('/users', [IamController::class, 'createUser'])->middleware('permission:core.users.create');
            Route::patch('/users/{id}', [IamController::class, 'updateUser'])->middleware('permission:core.users.update');
            Route::post('/users/{id}/roles', [IamController::class, 'assignRole'])->middleware('permission:core.iam.manage');
            Route::post('/users/{id}/overrides', [IamController::class, 'setOverride'])->middleware('permission:core.iam.manage');

            Route::get('/roles', [IamController::class, 'roles'])->middleware('permission:core.iam.view');
            Route::get('/roles/export', [IamController::class, 'exportRolesCsv'])->middleware('permission:core.iam.view');
            Route::post('/roles', [IamController::class, 'createRole'])->middleware('permission:core.iam.manage');
            Route::patch('/roles/{id}', [IamController::class, 'updateRole'])->middleware('permission:core.iam.manage');
            Route::get('/permissions', [IamController::class, 'permissions'])->middleware('permission:core.iam.view');
            Route::post('/simulate', [IamController::class, 'simulate'])->middleware('permission:core.iam.simulate');
            Route::get('/login-history', [AuditLogController::class, 'loginHistory'])->middleware('permission:core.audit.view');
        });

        // Module Management Engine
        Route::prefix('modules')->group(function () {
            Route::get('/', [ModuleController::class, 'index'])->middleware('permission:core.modules.view');
            Route::get('/export', [ModuleController::class, 'exportCsv'])->middleware('permission:core.modules.view');
            Route::post('/{slug}/install', [ModuleController::class, 'install'])->middleware('permission:core.modules.manage');
            Route::post('/{slug}/enable', [ModuleController::class, 'enable'])->middleware('permission:core.modules.manage');
            Route::post('/{slug}/disable', [ModuleController::class, 'disable'])->middleware('permission:core.modules.manage');
            Route::patch('/{slug}/configure', [ModuleController::class, 'configure'])->middleware('permission:core.modules.manage');
            Route::post('/{slug}/uninstall', [ModuleController::class, 'uninstall'])->middleware('permission:core.modules.manage');
        });

        // Audit Logs
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->middleware('permission:core.audit.view');
        Route::get('/audit-logs/verify', [AuditLogController::class, 'verify'])->middleware('permission:core.audit.view');
        Route::get('/audit-logs/export', [AuditLogController::class, 'exportCsv'])->middleware('permission:core.audit.view');

        // Settings
        Route::get('/settings', [SettingsController::class, 'index'])->middleware('permission:core.settings.view');
        Route::get('/settings/export', [SettingsController::class, 'exportCsv'])->middleware('permission:core.settings.view');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('permission:core.settings.manage');

        // Outbound Webhooks (installable non-core module)
        Route::prefix('webhooks')->group(function () {
            Route::get('/', [WebhookController::class, 'index'])->middleware('permission:webhooks.endpoints.view');
            Route::get('/deliveries', [WebhookController::class, 'deliveries'])->middleware('permission:webhooks.endpoints.view');
            Route::get('/export', [WebhookController::class, 'exportCsv'])->middleware('permission:webhooks.endpoints.view');
            Route::post('/', [WebhookController::class, 'store'])->middleware('permission:webhooks.endpoints.manage');
            Route::post('/{id}/toggle', [WebhookController::class, 'toggle'])->middleware('permission:webhooks.endpoints.manage');
            Route::post('/{id}/rotate-secret', [WebhookController::class, 'rotateSecret'])->middleware('permission:webhooks.endpoints.manage');
            Route::post('/{id}/test', [WebhookController::class, 'testPing'])->middleware('permission:webhooks.endpoints.manage');
            Route::delete('/{id}', [WebhookController::class, 'destroy'])->middleware('permission:webhooks.endpoints.manage');
        });

        // Phase 2: Contacts & Products
        Route::prefix('contacts')->group(function () {
            Route::get('/', [ContactsController::class, 'index'])->middleware('permission:contacts.records.view');
            Route::get('/export', [ContactsController::class, 'exportCsv'])->middleware('permission:contacts.records.view');
            Route::post('/', [ContactsController::class, 'store'])->middleware('permission:contacts.records.manage');
            Route::patch('/{id}', [ContactsController::class, 'update'])->middleware('permission:contacts.records.manage');
            Route::get('/{id}/statement', [ContactsController::class, 'statement'])->middleware('permission:contacts.records.view');
        });

        Route::prefix('products')->group(function () {
            Route::get('/', [ProductsController::class, 'index'])->middleware('permission:products.catalog.view');
            Route::post('/', [ProductsController::class, 'store'])->middleware('permission:products.catalog.manage');
            Route::patch('/{id}', [ProductsController::class, 'update'])->middleware('permission:products.catalog.manage');
            Route::get('/export', [ProductsController::class, 'exportCsv'])->middleware('permission:products.catalog.view');
            Route::get('/lookup', [ProductsController::class, 'lookup'])->middleware('permission:products.catalog.view');
            Route::get('/categories', [ProductsController::class, 'categories'])->middleware('permission:products.catalog.view');
            Route::post('/categories', [ProductsController::class, 'storeCategory'])->middleware('permission:products.catalog.manage');
            Route::get('/price-lists', [ProductsController::class, 'priceLists'])->middleware('permission:products.catalog.view');
            Route::post('/price-lists', [ProductsController::class, 'storePriceList'])->middleware('permission:products.catalog.manage');
            Route::get('/resolve-price', [ProductsController::class, 'resolvePrice'])->middleware('permission:products.catalog.view');
        });

        // Phase 2: CRM
        Route::prefix('crm')->group(function () {
            Route::get('/board', [CrmController::class, 'board'])->middleware('permission:crm.leads.view');
            Route::get('/export', [CrmController::class, 'exportCsv'])->middleware('permission:crm.leads.view');
            Route::post('/leads', [CrmController::class, 'storeLead'])->middleware('permission:crm.leads.manage');
            Route::post('/leads/{id}/stage', [CrmController::class, 'moveStage'])->middleware('permission:crm.leads.manage');
            Route::post('/leads/{id}/activities', [CrmController::class, 'addActivity'])->middleware('permission:crm.leads.manage');
            Route::post('/leads/{id}/convert-quote', [CrmController::class, 'convertToQuotation'])->middleware('permission:crm.leads.manage');
        });

        // Phase 2: Inventory
        Route::prefix('inventory')->group(function () {
            Route::get('/overview', [InventoryController::class, 'overview'])->middleware('permission:inventory.stock.view');
            Route::get('/moves/export', [InventoryController::class, 'exportMovesCsv'])->middleware('permission:inventory.stock.view');
            Route::get('/trace', [InventoryController::class, 'traceLotSerial'])->middleware('permission:inventory.stock.view');
            Route::post('/warehouses', [InventoryController::class, 'storeWarehouse'])->middleware('permission:inventory.stock.manage');
            Route::post('/adjust', [InventoryController::class, 'adjust'])->middleware('permission:inventory.stock.manage');
            Route::post('/transfer', [InventoryController::class, 'transfer'])->middleware('permission:inventory.stock.manage');
            Route::post('/cycle-count', [InventoryController::class, 'cycleCount'])->middleware('permission:inventory.stock.manage');
        });

        // Phase 2: Sales
        Route::prefix('sales')->group(function () {
            Route::get('/orders', [SalesController::class, 'index'])->middleware('permission:sales.orders.view');
            Route::get('/orders/export', [SalesController::class, 'exportOrdersCsv'])->middleware('permission:sales.orders.view');
            Route::post('/orders', [SalesController::class, 'store'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/revise', [SalesController::class, 'revise'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/accept', [SalesController::class, 'accept'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/confirm', [SalesController::class, 'confirm'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/deliver', [SalesController::class, 'deliver'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/cancel', [SalesController::class, 'cancel'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/return', [SalesController::class, 'returnOrder'])->middleware('permission:sales.orders.manage');
            Route::post('/orders/{id}/invoice', [SalesController::class, 'createInvoice'])->middleware('permission:sales.orders.manage');
            Route::get('/subscriptions', [SalesController::class, 'subscriptions'])->middleware('permission:sales.orders.view');
            Route::post('/subscriptions', [SalesController::class, 'storeSubscription'])->middleware('permission:sales.orders.manage');
            Route::patch('/subscriptions/{id}/status', [SalesController::class, 'updateSubscriptionStatus'])->middleware('permission:sales.orders.manage');
            Route::post('/subscriptions/{id}/bill', [SalesController::class, 'billSubscription'])->middleware('permission:sales.orders.manage');
        });

        // Phase 2: Purchase
        Route::prefix('purchase')->group(function () {
            Route::get('/orders', [PurchaseController::class, 'index'])->middleware('permission:purchase.orders.view');
            Route::get('/orders/export', [PurchaseController::class, 'exportOrdersCsv'])->middleware('permission:purchase.orders.view');
            Route::post('/orders', [PurchaseController::class, 'store'])->middleware('permission:purchase.orders.manage');
            Route::post('/orders/from-reorder', [PurchaseController::class, 'createFromReorder'])->middleware('permission:purchase.orders.manage');
            Route::post('/orders/{id}/approve', [PurchaseController::class, 'approve'])->middleware('permission:purchase.orders.manage');
            Route::post('/orders/{id}/cancel', [PurchaseController::class, 'cancel'])->middleware('permission:purchase.orders.manage');
            Route::post('/orders/{id}/receive', [PurchaseController::class, 'receive'])->middleware('permission:purchase.orders.manage');
            Route::post('/orders/{id}/bill', [PurchaseController::class, 'createBill'])->middleware('permission:purchase.orders.manage');
            Route::post('/orders/{id}/return', [PurchaseController::class, 'returnOrder'])->middleware('permission:purchase.orders.manage');
        });

        // Phase 2/3: Invoicing
        Route::prefix('invoicing')->group(function () {
            Route::get('/invoices', [InvoicingController::class, 'index'])->middleware('permission:invoicing.invoices.view');
            Route::get('/invoices/export', [InvoicingController::class, 'exportCsv'])->middleware('permission:invoicing.invoices.view');
            Route::post('/invoices', [InvoicingController::class, 'store'])->middleware('permission:invoicing.invoices.manage');
            Route::post('/invoices/{id}/post', [InvoicingController::class, 'post'])->middleware('permission:invoicing.invoices.manage');
            Route::post('/invoices/{id}/cancel', [InvoicingController::class, 'cancel'])->middleware('permission:invoicing.invoices.manage');
            Route::post('/invoices/{id}/credit-note', [InvoicingController::class, 'createCreditNote'])->middleware('permission:invoicing.invoices.manage');
            Route::post('/invoices/{id}/payments', [InvoicingController::class, 'registerPayment'])->middleware('permission:invoicing.invoices.manage');
            Route::post('/invoices/{id}/remind', [InvoicingController::class, 'remind'])->middleware('permission:invoicing.invoices.manage');
            Route::post('/dunning', [InvoicingController::class, 'runDunning'])->middleware('permission:invoicing.invoices.manage');
            Route::get('/invoices/{id}/print', [InvoicingController::class, 'printable'])->middleware('permission:invoicing.invoices.view');
        });

        // Phase 3: Double-Entry Accounting
        Route::prefix('accounting')->group(function () {
            Route::get('/overview', [AccountingController::class, 'overview'])->middleware('permission:accounting.ledger.view');
            Route::get('/trial-balance/export', [AccountingController::class, 'exportTrialBalanceCsv'])->middleware('permission:accounting.ledger.view');
            Route::get('/entries/export', [AccountingController::class, 'exportGeneralLedgerCsv'])->middleware('permission:accounting.ledger.view');
            Route::post('/accounts', [AccountingController::class, 'storeAccount'])->middleware('permission:accounting.ledger.manage');
            Route::post('/entries', [AccountingController::class, 'storeEntry'])->middleware('permission:accounting.ledger.manage');
            Route::post('/entries/{id}/reverse', [AccountingController::class, 'reverseEntry'])->middleware('permission:accounting.ledger.manage');
            Route::post('/periods/{id}/close', [AccountingController::class, 'closePeriod'])->middleware('permission:accounting.periods.lock');
            Route::post('/bank-lines', [AccountingController::class, 'storeBankLine'])->middleware('permission:accounting.ledger.manage');
            Route::post('/bank-lines/{id}/reconcile', [AccountingController::class, 'reconcileBankLine'])->middleware('permission:accounting.ledger.manage');
            Route::post('/bank-statements/import', [AccountingController::class, 'importBankStatements'])->middleware('permission:accounting.ledger.manage');
            Route::post('/bank-statements/auto-match', [AccountingController::class, 'autoMatchBankStatements'])->middleware('permission:accounting.ledger.manage');
            Route::post('/assets', [AccountingController::class, 'storeAsset'])->middleware('permission:accounting.ledger.manage');
            Route::post('/assets/depreciate-all', [AccountingController::class, 'depreciateAllAssets'])->middleware('permission:accounting.ledger.manage');
            Route::post('/assets/{id}/depreciate', [AccountingController::class, 'depreciateAsset'])->middleware('permission:accounting.ledger.manage');
            Route::post('/assets/{id}/dispose', [AccountingController::class, 'disposeAsset'])->middleware('permission:accounting.ledger.manage');
            Route::post('/recurring', [AccountingController::class, 'storeRecurringJournal'])->middleware('permission:accounting.ledger.manage');
            Route::post('/recurring/{id}/run', [AccountingController::class, 'runRecurringJournal'])->middleware('permission:accounting.ledger.manage');
            Route::post('/currency-rates', [AccountingController::class, 'storeCurrencyRate'])->middleware('permission:accounting.ledger.manage');
            Route::post('/budgets', [AccountingController::class, 'storeBudget'])->middleware('permission:accounting.ledger.manage');
        });

        // Phase 4: HR & Deterministic Payroll
        Route::prefix('hr')->group(function () {
            Route::get('/overview', [HrController::class, 'overview'])->middleware('permission:hr.employees.view');
            Route::get('/employees/export', [HrController::class, 'exportEmployeesCsv'])->middleware('permission:hr.employees.view');
            Route::post('/employees', [HrController::class, 'storeEmployee'])->middleware('permission:hr.employees.manage');
            Route::patch('/employees/{id}', [HrController::class, 'updateEmployee'])->middleware('permission:hr.employees.manage');
            Route::post('/attendance', [HrController::class, 'recordAttendance'])->middleware('permission:hr.employees.manage');
            Route::post('/leave', [HrController::class, 'requestLeave'])->middleware('permission:hr.employees.view');
            Route::post('/leave/{id}/approve', [HrController::class, 'approveLeave'])->middleware('permission:hr.employees.manage');
            Route::post('/leave/{id}/reject', [HrController::class, 'rejectLeave'])->middleware('permission:hr.employees.manage');
            Route::post('/jobs', [HrController::class, 'storeJob'])->middleware('permission:hr.employees.manage');
            Route::post('/jobs/{jobId}/applicants', [HrController::class, 'addApplicant'])->middleware('permission:hr.employees.manage');
            Route::patch('/applicants/{applicantId}/stage', [HrController::class, 'updateApplicantStage'])->middleware('permission:hr.employees.manage');
            Route::post('/applicants/{applicantId}/hire', [HrController::class, 'hireApplicant'])->middleware('permission:hr.employees.manage');
        });

        Route::prefix('payroll')->group(function () {
            Route::get('/runs', [PayrollController::class, 'index'])->middleware('permission:payroll.runs.view');
            Route::post('/runs', [PayrollController::class, 'generate'])->middleware('permission:payroll.runs.manage');
            Route::post('/runs/{id}/post', [PayrollController::class, 'approveAndPost'])->middleware('permission:payroll.runs.manage');
            Route::get('/runs/{id}/print', [PayrollController::class, 'printable'])->middleware('permission:payroll.runs.view');
            Route::get('/runs/{id}/export', [PayrollController::class, 'exportBankCsv'])->middleware('permission:payroll.runs.view');
        });

        // Phase 5: Operations & Productivity
        Route::prefix('projects')->group(function () {
            Route::get('/', [ProjectsController::class, 'overview'])->middleware('permission:projects.boards.view');
            Route::post('/', [ProjectsController::class, 'storeProject'])->middleware('permission:projects.boards.manage');
            Route::patch('/{projectId}/status', [ProjectsController::class, 'updateStatus'])->middleware('permission:projects.boards.manage');
            Route::post('/{projectId}/tasks', [ProjectsController::class, 'storeTask'])->middleware('permission:projects.boards.manage');
            Route::post('/tasks/{taskId}/move', [ProjectsController::class, 'moveTask'])->middleware('permission:projects.boards.manage');
            Route::post('/{projectId}/timesheets', [ProjectsController::class, 'logTime'])->middleware('permission:projects.boards.manage');
            Route::get('/{projectId}/timesheets/export', [ProjectsController::class, 'exportTimesheetsCsv'])->middleware('permission:projects.boards.view');
            Route::post('/{projectId}/invoice', [ProjectsController::class, 'generateInvoice'])->middleware('permission:projects.boards.manage');
        });

        Route::prefix('helpdesk')->group(function () {
            Route::get('/tickets', [HelpdeskController::class, 'index'])->middleware('permission:helpdesk.tickets.view');
            Route::get('/sla-summary', [HelpdeskController::class, 'slaSummary'])->middleware('permission:helpdesk.tickets.view');
            Route::get('/tickets/export', [HelpdeskController::class, 'exportCsv'])->middleware('permission:helpdesk.tickets.view');
            Route::post('/tickets', [HelpdeskController::class, 'store'])->middleware('permission:helpdesk.tickets.manage');
            Route::post('/tickets/{id}/stage', [HelpdeskController::class, 'updateStage'])->middleware('permission:helpdesk.tickets.manage');
            Route::patch('/tickets/{id}/assign', [HelpdeskController::class, 'assignTicket'])->middleware('permission:helpdesk.tickets.manage');
            Route::post('/tickets/{id}/comments', [HelpdeskController::class, 'addComment'])->middleware('permission:helpdesk.tickets.manage');
            Route::post('/tickets/{id}/escalate', [HelpdeskController::class, 'escalateToProject'])->middleware('permission:helpdesk.tickets.manage');
        });

        Route::prefix('pos')->group(function () {
            Route::get('/overview', [PosController::class, 'overview'])->middleware('permission:pos.register.view');
            Route::post('/shifts/open', [PosController::class, 'openShift'])->middleware('permission:pos.register.operate');
            Route::post('/shifts/{id}/close', [PosController::class, 'closeShift'])->middleware('permission:pos.register.operate');
            Route::get('/shifts/{id}/export', [PosController::class, 'exportShiftCsv'])->middleware('permission:pos.register.view');
            Route::post('/checkout', [PosController::class, 'checkout'])->middleware('permission:pos.register.operate');
            Route::post('/orders/{id}/refund', [PosController::class, 'refundOrder'])->middleware('permission:pos.register.operate');
        });

        Route::prefix('manufacturing')->group(function () {
            Route::get('/overview', [ManufacturingController::class, 'overview'])->middleware('permission:manufacturing.orders.view');
            Route::get('/orders/export', [ManufacturingController::class, 'exportOrdersCsv'])->middleware('permission:manufacturing.orders.view');
            Route::post('/work-centers', [ManufacturingController::class, 'storeWorkCenter'])->middleware('permission:manufacturing.orders.manage');
            Route::post('/boms', [ManufacturingController::class, 'storeBom'])->middleware('permission:manufacturing.orders.manage');
            Route::post('/orders', [ManufacturingController::class, 'storeOrder'])->middleware('permission:manufacturing.orders.manage');
            Route::get('/orders/{id}/availability', [ManufacturingController::class, 'availability'])->middleware('permission:manufacturing.orders.view');
            Route::post('/orders/{id}/produce', [ManufacturingController::class, 'produce'])->middleware('permission:manufacturing.orders.manage');
            Route::post('/orders/{id}/cancel', [ManufacturingController::class, 'cancelOrder'])->middleware('permission:manufacturing.orders.manage');
        });

        Route::prefix('documents')->group(function () {
            Route::get('/', [DocumentsController::class, 'index'])->middleware('permission:documents.files.view');
            Route::get('/export', [DocumentsController::class, 'exportCsv'])->middleware('permission:documents.files.view');
            Route::post('/', [DocumentsController::class, 'store'])->middleware('permission:documents.files.manage');
            Route::post('/upload', [DocumentsController::class, 'upload'])->middleware('permission:documents.files.manage');
            Route::get('/{id}/download', [DocumentsController::class, 'download'])->middleware('permission:documents.files.view');
            Route::patch('/{id}', [DocumentsController::class, 'update'])->middleware('permission:documents.files.manage');
        });

        // Phase 6: AI Assistant, Workflows, No-Code App Builder, BI Reports
        Route::prefix('ai')->group(function () {
            Route::get('/overview', [AiController::class, 'overview'])->middleware('permission:ai.assistant.use');
            Route::get('/logs/export', [AiController::class, 'exportLogsCsv'])->middleware('permission:ai.assistant.use');
            Route::post('/providers', [AiController::class, 'saveProvider'])->middleware('permission:ai.assistant.approve');
            Route::post('/prompt', [AiController::class, 'prompt'])->middleware('permission:ai.assistant.use');
            Route::post('/actions/{id}/approve', [AiController::class, 'approve'])->middleware('permission:ai.assistant.approve');
            Route::post('/actions/{id}/reject', [AiController::class, 'reject'])->middleware('permission:ai.assistant.approve');
            Route::post('/draft-workflow', [AiController::class, 'draftWorkflow'])->middleware('permission:ai.assistant.use');
            Route::post('/providers/{id}/test', [AiController::class, 'testProvider'])->middleware('permission:ai.assistant.approve');
        });

        Route::prefix('workflows')->group(function () {
            Route::get('/', [WorkflowController::class, 'index'])->middleware('permission:workflow.flows.view');
            Route::post('/', [WorkflowController::class, 'store'])->middleware('permission:workflow.flows.manage');
            Route::post('/{id}/publish', [WorkflowController::class, 'publish'])->middleware('permission:workflow.flows.manage');
            Route::post('/{id}/unpublish', [WorkflowController::class, 'unpublish'])->middleware('permission:workflow.flows.manage');
            Route::get('/{id}/executions/export', [WorkflowController::class, 'exportExecutionsCsv'])->middleware('permission:workflow.flows.view');
            Route::post('/{id}/execute', [WorkflowController::class, 'execute'])->middleware('permission:workflow.flows.manage');
        });

        Route::prefix('app-builder')->group(function () {
            Route::get('/', [AppBuilderController::class, 'index'])->middleware('permission:app_builder.apps.view');
            Route::post('/apps', [AppBuilderController::class, 'storeApp'])->middleware('permission:app_builder.apps.manage');
            Route::patch('/apps/{appId}', [AppBuilderController::class, 'updateApp'])->middleware('permission:app_builder.apps.manage');
            Route::get('/apps/{appId}/export', [AppBuilderController::class, 'exportCsv'])->middleware('permission:app_builder.apps.view');
            Route::post('/apps/{appId}/records', [AppBuilderController::class, 'storeRecord'])->middleware('permission:app_builder.apps.view');
            Route::patch('/apps/{appId}/records/{recordId}', [AppBuilderController::class, 'updateRecord'])->middleware('permission:app_builder.apps.view');
            Route::delete('/apps/{appId}/records/{recordId}', [AppBuilderController::class, 'destroyRecord'])->middleware('permission:app_builder.apps.view');
        });

        Route::prefix('reports')->group(function () {
            Route::get('/', [ReportsController::class, 'index'])->middleware('permission:reports.builder.view');
            Route::post('/', [ReportsController::class, 'store'])->middleware('permission:reports.builder.manage');
            Route::post('/run', [ReportsController::class, 'run'])->middleware('permission:reports.builder.view');
            Route::post('/export', [ReportsController::class, 'exportCsv'])->middleware('permission:reports.builder.view');
        });

        // Phase 7: Marketplace & SaaS Provisioning
        Route::prefix('marketplace')->group(function () {
            Route::get('/', [MarketplaceController::class, 'index'])->middleware('permission:marketplace.listings.view');
            Route::get('/export', [MarketplaceController::class, 'exportCsv'])->middleware('permission:marketplace.listings.view');
            Route::post('/{slug}/install', [MarketplaceController::class, 'install'])->middleware('permission:marketplace.listings.install');
            Route::post('/{slug}/uninstall', [MarketplaceController::class, 'uninstall'])->middleware('permission:marketplace.listings.install');
        });

        Route::prefix('saas')->group(function () {
            Route::get('/overview', [SaasController::class, 'overview'])->middleware('permission:saas.tenants.view');
            Route::post('/tenants', [SaasController::class, 'provisionTenant'])->middleware('permission:saas.tenants.manage');
            Route::post('/tenants/{tenantId}/plan', [SaasController::class, 'changePlan'])->middleware('permission:saas.tenants.manage');
            Route::patch('/tenants/{tenantId}/status', [SaasController::class, 'setStatus'])->middleware('permission:saas.tenants.manage');
            Route::get('/tenants/{tenantId}/export', [SaasController::class, 'exportTenant'])->middleware('permission:saas.tenants.manage');
        });

        // Website CMS, eCommerce & Data Migration
        Route::prefix('website')->group(function () {
            Route::get('/overview', [WebsiteController::class, 'overview'])->middleware('permission:website.pages.view');
            Route::get('/export', [WebsiteController::class, 'exportCsv'])->middleware('permission:website.pages.view');
            Route::post('/pages', [WebsiteController::class, 'storePage'])->middleware('permission:website.pages.manage');
            Route::patch('/pages/{id}', [WebsiteController::class, 'updatePage'])->middleware('permission:website.pages.manage');
            Route::post('/pages/{id}/publish', [WebsiteController::class, 'publishPage'])->middleware('permission:website.pages.manage');
            Route::post('/pages/{id}/unpublish', [WebsiteController::class, 'unpublishPage'])->middleware('permission:website.pages.manage');
            Route::post('/posts', [WebsiteController::class, 'storePost'])->middleware('permission:website.pages.manage');
        });

        Route::prefix('ecommerce')->group(function () {
            Route::get('/overview', [EcommerceController::class, 'overview'])->middleware('permission:ecommerce.store.view');
            Route::get('/orders/export', [EcommerceController::class, 'exportOrdersCsv'])->middleware('permission:ecommerce.store.view');
            Route::patch('/orders/{id}/status', [EcommerceController::class, 'updateOrderStatus'])->middleware('permission:ecommerce.store.manage');
            Route::post('/cart', [EcommerceController::class, 'saveCart'])->middleware('permission:ecommerce.store.view');
            Route::post('/coupons', [EcommerceController::class, 'storeCoupon'])->middleware('permission:ecommerce.store.manage');
            Route::post('/coupons/{id}/toggle', [EcommerceController::class, 'toggleCoupon'])->middleware('permission:ecommerce.store.manage');
            Route::post('/checkout', [EcommerceController::class, 'checkout'])->middleware('permission:ecommerce.store.manage');
            Route::post('/reviews', [EcommerceController::class, 'storeReview'])->middleware('permission:ecommerce.store.view');
        });

        Route::prefix('data-import')->group(function () {
            Route::get('/batches', [DataImportController::class, 'index'])->middleware('permission:data_import.batches.view');
            Route::get('/batches/{id}/export', [DataImportController::class, 'exportBatchCsv'])->middleware('permission:data_import.batches.view');
            Route::post('/preview', [DataImportController::class, 'preview'])->middleware('permission:data_import.batches.run');
            Route::post('/batches/{id}/commit', [DataImportController::class, 'commit'])->middleware('permission:data_import.batches.run');
            Route::post('/batches/{id}/rollback', [DataImportController::class, 'rollback'])->middleware('permission:data_import.batches.run');
        });

        // Business Operations: Expenses & Fleet
        Route::prefix('expenses')->group(function () {
            Route::get('/claims', [ExpensesController::class, 'index'])->middleware('permission:expenses.claims.view');
            Route::get('/claims/export', [ExpensesController::class, 'exportCsv'])->middleware('permission:expenses.claims.view');
            Route::post('/claims', [ExpensesController::class, 'store'])->middleware('permission:expenses.claims.view');
            Route::post('/claims/{id}/approve', [ExpensesController::class, 'approveAndPost'])->middleware('permission:expenses.claims.approve');
            Route::post('/claims/{id}/reject', [ExpensesController::class, 'reject'])->middleware('permission:expenses.claims.approve');
        });

        Route::prefix('fleet')->group(function () {
            Route::get('/vehicles', [FleetController::class, 'index'])->middleware('permission:fleet.vehicles.view');
            Route::get('/vehicles/export', [FleetController::class, 'exportCsv'])->middleware('permission:fleet.vehicles.view');
            Route::post('/vehicles', [FleetController::class, 'storeVehicle'])->middleware('permission:fleet.vehicles.manage');
            Route::patch('/vehicles/{id}/status', [FleetController::class, 'updateStatus'])->middleware('permission:fleet.vehicles.manage');
            Route::post('/vehicles/{id}/maintenance', [FleetController::class, 'logMaintenance'])->middleware('permission:fleet.vehicles.manage');
        });

        // Phase 10: Marketing, Enterprise Assets, Collaboration & Partner Portal
        Route::prefix('marketing')->group(function () {
            Route::get('/overview', [MarketingController::class, 'overview'])->middleware('permission:marketing.campaigns.view');
            Route::post('/lists', [MarketingController::class, 'storeList'])->middleware('permission:marketing.campaigns.manage');
            Route::get('/lists/{listId}/export', [MarketingController::class, 'exportListCsv'])->middleware('permission:marketing.campaigns.view');
            Route::post('/lists/{listId}/subscribers', [MarketingController::class, 'addSubscriber'])->middleware('permission:marketing.campaigns.manage');
            Route::post('/lists/{listId}/import-contacts', [MarketingController::class, 'importContacts'])->middleware('permission:marketing.campaigns.manage');
            Route::post('/subscribers/{subscriberId}/unsubscribe', [MarketingController::class, 'unsubscribe'])->middleware('permission:marketing.campaigns.manage');
            Route::post('/campaigns', [MarketingController::class, 'storeAndSendCampaign'])->middleware('permission:marketing.campaigns.manage');
        });

        Route::prefix('assets')->group(function () {
            Route::get('/', [AssetsController::class, 'index'])->middleware('permission:assets.registry.view');
            Route::get('/export', [AssetsController::class, 'exportCsv'])->middleware('permission:assets.registry.view');
            Route::post('/', [AssetsController::class, 'store'])->middleware('permission:assets.registry.manage');
            Route::patch('/{id}/status', [AssetsController::class, 'updateStatus'])->middleware('permission:assets.registry.manage');
        });

        Route::prefix('collaboration')->group(function () {
            Route::get('/channels', [CollaborationController::class, 'channels'])->middleware('permission:collaboration.channels.view');
            Route::get('/channels/{channelId}/export', [CollaborationController::class, 'exportChannelCsv'])->middleware('permission:collaboration.channels.view');
            Route::post('/channels', [CollaborationController::class, 'storeChannel'])->middleware('permission:collaboration.channels.post');
            Route::post('/channels/{channelId}/messages', [CollaborationController::class, 'postChannelMessage'])->middleware('permission:collaboration.channels.post');
            Route::get('/comments', [CollaborationController::class, 'recordComments'])->middleware('permission:collaboration.channels.view');
            Route::post('/comments', [CollaborationController::class, 'storeRecordComment'])->middleware('permission:collaboration.channels.post');
        });

        Route::prefix('portal')->group(function () {
            Route::get('/summary', [PortalController::class, 'summary'])->middleware('permission:portal.records.view');
            Route::get('/export', [PortalController::class, 'exportStatementCsv'])->middleware('permission:portal.records.view');
            Route::post('/tickets', [PortalController::class, 'submitTicket'])->middleware('permission:portal.records.view');
            Route::post('/orders/{id}/accept', [PortalController::class, 'acceptOrder'])->middleware('permission:portal.records.view');
        });

        // Industry Verticals: Healthcare EMR, Education LMS & NGO Grants
        Route::prefix('healthcare')->group(function () {
            Route::get('/overview', [HealthcareController::class, 'overview'])->middleware('permission:healthcare.patients.view');
            Route::get('/encounters/export', [HealthcareController::class, 'exportEncountersCsv'])->middleware('permission:healthcare.patients.view');
            Route::post('/patients', [HealthcareController::class, 'storePatient'])->middleware('permission:healthcare.records.manage');
            Route::post('/encounters', [HealthcareController::class, 'storeEncounter'])->middleware('permission:healthcare.records.manage');
            Route::patch('/encounters/{id}', [HealthcareController::class, 'updateEncounter'])->middleware('permission:healthcare.records.manage');
            Route::post('/encounters/{id}/bill', [HealthcareController::class, 'billEncounter'])->middleware('permission:healthcare.records.manage');
        });

        Route::prefix('education')->group(function () {
            Route::get('/overview', [EducationController::class, 'overview'])->middleware('permission:education.courses.view');
            Route::post('/courses', [EducationController::class, 'storeCourse'])->middleware('permission:education.courses.manage');
            Route::get('/courses/{courseId}/roster/export', [EducationController::class, 'exportRosterCsv'])->middleware('permission:education.courses.view');
            Route::post('/courses/{courseId}/enrollments', [EducationController::class, 'enrollStudent'])->middleware('permission:education.courses.manage');
            Route::patch('/enrollments/{enrollmentId}', [EducationController::class, 'updateEnrollment'])->middleware('permission:education.courses.manage');
            Route::post('/enrollments/{enrollmentId}/invoice', [EducationController::class, 'billEnrollment'])->middleware('permission:education.courses.manage');
        });

        Route::prefix('grants')->group(function () {
            Route::get('/overview', [GrantsController::class, 'overview'])->middleware('permission:grants.funds.view');
            Route::get('/export', [GrantsController::class, 'exportCsv'])->middleware('permission:grants.funds.view');
            Route::post('/programs', [GrantsController::class, 'storeProgram'])->middleware('permission:grants.funds.manage');
            Route::post('/programs/{programId}/budget-lines', [GrantsController::class, 'storeBudgetLine'])->middleware('permission:grants.funds.manage');
            Route::patch('/programs/{programId}/status', [GrantsController::class, 'updateStatus'])->middleware('permission:grants.funds.manage');
            Route::post('/programs/{programId}/disbursements', [GrantsController::class, 'storeDisbursement'])->middleware('permission:grants.funds.manage');
        });
    });
});
