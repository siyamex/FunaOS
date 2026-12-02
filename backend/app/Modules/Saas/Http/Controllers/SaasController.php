<?php

namespace App\Modules\Saas\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Models\Permission;
use App\Core\IAM\Models\Role;
use App\Core\IAM\Models\UserRoleAssignment;
use App\Core\ModuleEngine\Services\ModuleManager;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Saas\Models\SaasSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SaasController
{
    private const PLANS = [
        'starter' => ['max_users' => 10, 'max_companies' => 1, 'monthly_price' => '49.00'],
        'growth' => ['max_users' => 50, 'max_companies' => 5, 'monthly_price' => '199.00'],
        'enterprise' => ['max_users' => 500, 'max_companies' => 50, 'monthly_price' => '599.00'],
    ];

    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly ModuleManager $moduleManager,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();
        $tenant = $this->context->tenant();

        $sub = SaasSubscription::query()->firstOrCreate(
            ['tenant_id' => $tenant->id],
            [
                'plan_code' => $tenant->plan ?? 'enterprise',
                'status' => 'active',
                ...self::PLANS[$tenant->plan ?? 'enterprise'] ?? self::PLANS['enterprise'],
                'current_period_ends_at' => now()->addMonth(),
            ],
        );

        return response()->json([
            'data' => [
                'plans' => self::PLANS,
                'current_subscription' => $sub,
                'usage' => [
                    'users' => User::query()->where('tenant_id', $tenant->id)->count(),
                    'companies' => Company::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(),
                    'enabled_modules' => $this->modules->enabledSlugsForTenant($tenant->id)->count(),
                ],
                'tenants' => Tenant::query()->with('companies:id,tenant_id,name,code')->orderBy('name')->get(),
            ],
        ]);
    }

    public function provisionTenant(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'tenant_name' => ['required', 'string', 'max:255'],
            'company_name' => ['required', 'string', 'max:255'],
            'company_code' => ['required', 'string', 'max:16', 'alpha_dash'],
            'currency_code' => ['required', 'string', 'size:3'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email'],
            'admin_password' => ['required', 'string', 'min:8'],
            'plan_code' => ['required', 'in:starter,growth,enterprise'],
        ]);

        $slug = Str::slug($data['tenant_name']);
        if (Tenant::query()->where('slug', $slug)->exists()) {
            throw new DomainException("Tenant slug [{$slug}] already exists.", 'TENANT_EXISTS', 422);
        }

        $planSpec = self::PLANS[$data['plan_code']];

        $result = DB::transaction(function () use ($data, $slug, $planSpec) {
            $tenant = Tenant::query()->create([
                'name' => $data['tenant_name'],
                'slug' => $slug,
                'status' => 'active',
                'plan' => $data['plan_code'],
            ]);

            $company = Company::query()->withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'name' => $data['company_name'],
                'code' => strtoupper($data['company_code']),
                'currency_code' => strtoupper($data['currency_code']),
                'locale' => 'en',
                'timezone' => 'UTC',
                'country_code' => 'US',
                'is_active' => true,
            ]);

            $admin = User::query()->create([
                'tenant_id' => $tenant->id,
                'default_company_id' => $company->id,
                'name' => $data['admin_name'],
                'email' => mb_strtolower($data['admin_email']),
                'password' => $data['admin_password'],
                'status' => 'active',
                'email_verified_at' => now(),
            ]);
            $admin->companies()->attach($company->id, ['is_default' => true, 'joined_at' => now()]);

            foreach (['core-platform', 'core-iam', 'core-audit'] as $coreSlug) {
                $this->moduleManager->install($tenant, $coreSlug, $admin, true);
            }

            $role = Role::query()->withoutGlobalScopes()->create([
                'tenant_id' => $tenant->id,
                'slug' => 'super-admin',
                'name' => 'Tenant Super Admin',
                'is_system' => true,
            ]);

            $sync = [];
            foreach (Permission::query()->get() as $perm) {
                $sync[$perm->id] = ['scope' => 'all', 'field_rules' => json_encode(['hidden' => [], 'readonly' => []])];
            }
            $role->permissions()->sync($sync);

            UserRoleAssignment::query()->create(['user_id' => $admin->id, 'role_id' => $role->id, 'company_id' => null]);

            $sub = SaasSubscription::query()->create([
                'tenant_id' => $tenant->id,
                'plan_code' => $data['plan_code'],
                'status' => 'active',
                ...$planSpec,
                'current_period_ends_at' => now()->addMonth(),
            ]);

            return ['tenant' => $tenant, 'company' => $company, 'subscription' => $sub];
        });

        $this->audit->record('saas.tenant.provisioned', 'tenant', $result['tenant']->id, null, ['plan' => $data['plan_code']]);

        return response()->json(['data' => $result], 201);
    }

    public function changePlan(Request $request, string $tenantId): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['plan_code' => ['required', 'in:starter,growth,enterprise']]);
        $tenant = Tenant::query()->findOrFail($tenantId);
        $planSpec = self::PLANS[$data['plan_code']];

        $tenant->update(['plan' => $data['plan_code']]);
        $sub = SaasSubscription::query()->updateOrCreate(
            ['tenant_id' => $tenant->id],
            ['plan_code' => $data['plan_code'], 'status' => 'active', ...$planSpec],
        );

        return response()->json(['data' => $sub]);
    }

    public function setStatus(Request $request, string $tenantId): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate(['status' => ['required', 'in:active,suspended']]);
        $tenant = Tenant::query()->findOrFail($tenantId);

        if ($data['status'] === 'suspended' && $tenant->id === $this->context->tenantId()) {
            throw new DomainException('Cannot suspend the currently active tenant session.', 'CANNOT_SUSPEND_CURRENT_TENANT', 422);
        }

        $oldStatus = $tenant->status;
        $tenant->update(['status' => $data['status']]);
        $this->audit->record('saas.tenant.status_changed', 'tenant', $tenant->id, ['status' => $oldStatus], ['status' => $tenant->status]);

        return response()->json(['data' => $tenant->fresh()]);
    }

    public function exportTenant(string $tenantId): JsonResponse
    {
        $this->ensureEnabled();
        $tenant = Tenant::query()->findOrFail($tenantId);

        $companies = Company::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'currency_code', 'country_code', 'is_active']);

        $users = User::query()
            ->where('tenant_id', $tenant->id)
            ->orderBy('email')
            ->get(['id', 'name', 'email', 'locale', 'timezone', 'status', 'mfa_enabled']);

        $contacts = Contact::query()->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->get(['id', 'company_id', 'name', 'email', 'is_customer', 'is_supplier']);

        $export = [
            'exported_at' => now()->toIso8601String(),
            'tenant' => [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'plan' => $tenant->plan,
                'status' => $tenant->status,
            ],
            'companies' => $companies,
            'users' => $users,
            'contacts' => $contacts,
            'enabled_modules' => $this->modules->enabledSlugsForTenant($tenant->id)->values(),
            'metrics' => [
                'invoices_count' => Invoice::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(),
                'journal_entries_count' => JournalEntry::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->count(),
            ],
        ];

        $this->audit->record('saas.tenant.exported', 'tenant', $tenant->id, null, ['companies' => $companies->count(), 'users' => $users->count()]);

        return response()->json(['data' => $export]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'saas')) {
            throw new DomainException('SaaS module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
