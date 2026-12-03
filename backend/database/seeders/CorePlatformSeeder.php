<?php

namespace Database\Seeders;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Models\Permission;
use App\Core\IAM\Models\Role;
use App\Core\IAM\Models\UserRoleAssignment;
use App\Core\ModuleEngine\Services\ModuleManager;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Notifications\Services\NotificationService;
use App\Core\Settings\Services\SettingsService;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Department;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Inventory\Models\StockQuant;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Products\Models\Product;
use Illuminate\Database\Seeder;

class CorePlatformSeeder extends Seeder
{
    public function run(): void
    {
        /** @var ModuleRegistry $registry */
        $registry = app(ModuleRegistry::class);
        /** @var ModuleManager $moduleManager */
        $moduleManager = app(ModuleManager::class);
        /** @var NotificationService $notifications */
        $notifications = app(NotificationService::class);
        /** @var SettingsService $settings */
        $settings = app(SettingsService::class);
        /** @var AuditLogService $audit */
        $audit = app(AuditLogService::class);

        $registry->syncCatalog();

        $tenant = Tenant::query()->firstOrCreate(
            ['slug' => 'acme-global'],
            [
                'name' => 'Acme Global Group (Demo)',
                'status' => 'active',
                'plan' => 'enterprise',
                'isolation_mode' => 'shared_db',
                'settings' => ['demo_environment' => true],
            ],
        );

        $hq = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'ACME-HQ'],
            [
                'name' => 'Acme Global HQ',
                'legal_name' => 'Acme Global Holdings Inc.',
                'currency_code' => 'USD',
                'locale' => 'en',
                'timezone' => 'UTC',
                'fiscal_year_start_month' => 1,
                'country_code' => 'US',
                'is_active' => true,
            ],
        );

        $mv = Company::query()->withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'code' => 'ACME-MV'],
            [
                'parent_company_id' => $hq->id,
                'name' => 'Acme Maldives Operations',
                'legal_name' => 'Acme Maldives Pvt Ltd',
                'currency_code' => 'MVR',
                'locale' => 'en',
                'timezone' => 'Indian/Maldives',
                'fiscal_year_start_month' => 1,
                'country_code' => 'MV',
                'is_active' => true,
            ],
        );

        Department::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $hq->id, 'code' => 'EXEC'],
            ['tenant_id' => $tenant->id, 'name' => 'Executive & Operations'],
        );

        Department::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $hq->id, 'code' => 'FIN'],
            ['tenant_id' => $tenant->id, 'name' => 'Finance & Compliance'],
        );

        $admin = User::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'email' => 'admin@funaos.local'],
            [
                'default_company_id' => $hq->id,
                'name' => 'Amina Rasheed',
                'password' => 'Admin@123456',
                'locale' => 'en',
                'timezone' => 'UTC',
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        $analyst = User::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'email' => 'analyst@funaos.local'],
            [
                'default_company_id' => $mv->id,
                'name' => 'Ibrahim Nizar',
                'password' => 'Analyst@123456',
                'locale' => 'en',
                'timezone' => 'Indian/Maldives',
                'status' => 'active',
                'email_verified_at' => now(),
            ],
        );

        $admin->companies()->syncWithoutDetaching([
            $hq->id => ['is_default' => true, 'joined_at' => now()],
            $mv->id => ['is_default' => false, 'joined_at' => now()],
        ]);
        $analyst->companies()->syncWithoutDetaching([
            $mv->id => ['is_default' => true, 'joined_at' => now()],
        ]);

        // Install & enable Phase 1 core modules + Phase 2-5 business modules in dependency order
        foreach ([
            'core-platform',
            'core-iam',
            'core-audit',
            'contacts',
            'products',
            'crm',
            'inventory',
            'sales',
            'purchase',
            'accounting',
            'invoicing',
            'hr',
            'payroll',
            'projects',
            'helpdesk',
            'pos',
            'manufacturing',
            'documents',
            'ai-assistant',
            'workflow',
            'app-builder',
            'reports',
            'marketplace',
            'saas',
            'website',
            'ecommerce',
            'data-import',
            'expenses',
            'fleet',
            'marketing',
            'assets',
            'collaboration',
            'portal',
            'healthcare',
            'education',
            'grants',
        ] as $modSlug) {
            $moduleManager->install($tenant, $modSlug, $admin, true);
        }

        // Seed Phase 2/3 baseline demo data for HQ company
        /** @var AccountingService $accounting */
        $accounting = app(AccountingService::class);
        /** @var InventoryService $inventory */
        $inventory = app(InventoryService::class);

        $accounting->ensureDefaultCoa($hq);
        $accounting->ensureDefaultCoa($mv);
        $whHq = $inventory->ensureDefaultWarehouse($hq);

        Contact::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $hq->id, 'email' => 'procurement@northstar.example'],
            [
                'tenant_id' => $tenant->id,
                'type' => 'company',
                'is_customer' => true,
                'is_supplier' => false,
                'name' => 'Northstar Retail Ltd',
                'phone' => '+1-555-0142',
                'currency_code' => 'USD',
                'payment_terms_days' => 30,
            ],
        );

        Contact::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $hq->id, 'email' => 'orders@pacificsupply.example'],
            [
                'tenant_id' => $tenant->id,
                'type' => 'company',
                'is_customer' => false,
                'is_supplier' => true,
                'name' => 'Pacific Hardware Supply',
                'phone' => '+1-555-0199',
                'currency_code' => 'USD',
                'payment_terms_days' => 15,
            ],
        );

        $laptop = Product::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $hq->id, 'sku' => 'HW-POS-100'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'FunaPOS Terminal Pro',
                'product_type' => 'storable',
                'uom' => 'unit',
                'sale_price' => '850.000000',
                'cost_price' => '520.000000',
                'tax_rate_percent' => '10.0000',
                'reorder_min_qty' => '5.000000',
                'reorder_target_qty' => '25.000000',
            ],
        );

        $setupService = Product::query()->withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $hq->id, 'sku' => 'SVC-ONBOARD'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Enterprise Onboarding Package',
                'product_type' => 'service',
                'uom' => 'project',
                'sale_price' => '1500.000000',
                'cost_price' => '600.000000',
                'tax_rate_percent' => '10.0000',
            ],
        );

        if ($inventory->reorderProposals($hq->id) !== [] || StockQuant::query()->withoutGlobalScopes()->where('product_id', $laptop->id)->count() === 0) {
            $inventory->recordMove(
                product: $laptop,
                warehouse: $whHq,
                moveType: 'receipt',
                quantityDelta: '20',
                reference: 'OPEN-STOCK-001',
                unitCost: '520.000000',
                notes: 'Initial opening stock balance',
                actor: $admin,
            );
        }

        // Roles with inheritance
        $viewerRole = Role::query()->withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'workspace-viewer'],
            [
                'name' => 'Workspace Viewer',
                'description' => 'Base read-only access to dashboard and company overview.',
                'is_system' => true,
            ],
        );

        $auditorRole = Role::query()->withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'compliance-auditor'],
            [
                'parent_role_id' => $viewerRole->id,
                'name' => 'Compliance Auditor',
                'description' => 'Inherits Workspace Viewer and adds Audit Log & IAM inspection.',
                'is_system' => false,
            ],
        );

        $superAdminRole = Role::query()->withoutGlobalScopes()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'slug' => 'super-admin'],
            [
                'name' => 'Tenant Super Admin',
                'description' => 'Full platform, IAM, module, and system administration.',
                'is_system' => true,
            ],
        );

        $allPerms = Permission::query()->get()->keyBy('key');

        $viewerRole->permissions()->sync([
            $allPerms['core.dashboard.view']->id => ['scope' => 'company', 'field_rules' => json_encode(['hidden' => [], 'readonly' => []])],
            $allPerms['core.companies.view']->id => ['scope' => 'company', 'field_rules' => json_encode(['hidden' => [], 'readonly' => []])],
        ]);

        $auditorRole->permissions()->sync([
            $allPerms['core.audit.view']->id => ['scope' => 'all', 'field_rules' => json_encode(['hidden' => [], 'readonly' => []])],
            $allPerms['core.iam.view']->id => ['scope' => 'all', 'field_rules' => json_encode(['hidden' => [], 'readonly' => []])],
        ]);

        $superSync = [];
        foreach ($allPerms as $perm) {
            $superSync[$perm->id] = ['scope' => 'all', 'field_rules' => json_encode(['hidden' => [], 'readonly' => []])];
        }
        $superAdminRole->permissions()->sync($superSync);

        UserRoleAssignment::query()->firstOrCreate([
            'user_id' => $admin->id,
            'role_id' => $superAdminRole->id,
            'company_id' => null,
        ]);

        UserRoleAssignment::query()->firstOrCreate([
            'user_id' => $analyst->id,
            'role_id' => $auditorRole->id,
            'company_id' => $mv->id,
        ]);

        $settings->set('branding', 'platform_title', 'FunaOS Enterprise', $tenant->id, null, null, false, $admin);
        $settings->set('localization', 'date_format', 'YYYY-MM-DD', $tenant->id, $hq->id, null, false, $admin);

        $notifications->send(
            recipient: $admin,
            title: 'FunaOS Phase 1 Core Initialized',
            body: 'Multi-company isolation, RBAC/ABAC Permission Simulator, Module Engine, and hash-chained Audit Ledger are active.',
            type: 'system',
            severity: 'success',
            actionUrl: '/modules',
            companyId: $hq->id,
        );

        $audit->record(
            event: 'system.seeded',
            auditableType: 'tenant',
            auditableId: $tenant->id,
            newValues: ['companies' => 2, 'users' => 2, 'core_modules' => 3],
            tenantId: $tenant->id,
            companyId: $hq->id,
            actor: $admin,
        );
    }
}
