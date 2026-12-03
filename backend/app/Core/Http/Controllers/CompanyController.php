<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\Shared\CsvExport;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Department;
use App\Models\User;
use App\Modules\Saas\Models\SaasSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly AuditLogService $audit,
        private readonly PermissionEvaluator $permissions,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $this->permissions->scopeFor($user, 'core.companies.view', $this->context->company()) === 'all';

        $companies = $canViewAll
            ? Company::query()->with('departments')->orderBy('name')->get()
            : $user->companies()->with('departments')->orderBy('name')->get();

        return response()->json(['data' => $companies]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        $canViewAll = $this->permissions->scopeFor($user, 'core.companies.view', $this->context->company()) === 'all';

        $companies = $canViewAll
            ? Company::query()->with('departments')->orderBy('name')->get()
            : $user->companies()->with('departments')->orderBy('name')->get();

        $rows = $companies->map(fn (Company $c) => [
            $c->code,
            $c->name,
            $c->currency_code,
            $c->timezone,
            $c->country_code,
            $c->departments->pluck('name')->implode(', '),
            $c->is_active ? 'active' : 'inactive',
        ])->all();

        $this->audit->record(
            event: 'companies.exported',
            auditableType: 'company',
            auditableId: $this->context->tenantId(),
            newValues: ['row_count' => count($rows)],
            actor: $user,
            request: $request,
        );

        return CsvExport::streamDownload(
            'companies-directory-'.now()->format('Y-m-d').'.csv',
            ['Code', 'Name', 'Currency', 'Timezone', 'Country', 'Departments', 'Status'],
            $rows,
        );
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'currency_code' => ['required', 'string', 'size:3'],
            'locale' => ['required', 'string', 'max:16'],
            'timezone' => ['required', 'string', 'max:64'],
            'country_code' => ['required', 'string', 'size:2'],
            'fiscal_year_start_month' => ['integer', 'min:1', 'max:12'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $tenantId = $this->context->tenantId();

        $subscription = SaasSubscription::query()->where('tenant_id', $tenantId)->first();
        if ($subscription && $subscription->max_companies > 0) {
            $currentCompanies = Company::query()->withoutGlobalScopes()->where('tenant_id', $tenantId)->count();
            if ($currentCompanies >= $subscription->max_companies) {
                return response()->json([
                    'error' => [
                        'code' => 'QUOTA_EXCEEDED',
                        'message' => "Plan company quota ({$subscription->max_companies}) reached. Upgrade plan to add more entities.",
                    ],
                ], 422);
            }
        }

        if (Company::query()->where('tenant_id', $tenantId)->where('code', strtoupper($data['code']))->exists()) {
            return response()->json([
                'error' => ['code' => 'DUPLICATE_CODE', 'message' => 'Company code already exists in this tenant.'],
            ], 422);
        }

        $company = Company::query()->create([
            ...$data,
            'code' => strtoupper($data['code']),
            'currency_code' => strtoupper($data['currency_code']),
            'country_code' => strtoupper($data['country_code']),
            'tenant_id' => $tenantId,
            'is_active' => true,
        ]);

        // Creator gets immediate membership
        $company->users()->attach($user->id, ['is_default' => false, 'joined_at' => now()]);

        $this->audit->record(
            event: 'company.created',
            auditableType: 'company',
            auditableId: $company->id,
            newValues: ['name' => $company->name, 'code' => $company->code],
            companyId: $company->id,
            actor: $user,
            request: $request,
        );

        return response()->json(['data' => $company], 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $company = Company::query()->findOrFail($id);
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'currency_code' => ['sometimes', 'string', 'size:3'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'fiscal_year_start_month' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'is_active' => ['sometimes', 'boolean'],
            'branding' => ['nullable', 'array'],
        ]);

        $old = $company->only(array_keys($data));
        $company->update($data);

        $this->audit->record(
            event: 'company.updated',
            auditableType: 'company',
            auditableId: $company->id,
            oldValues: $old,
            newValues: $data,
            companyId: $company->id,
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $company->fresh()]);
    }

    public function switchActive(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $user->companies()
            ->where('companies.id', $id)
            ->where('companies.is_active', true)
            ->first();

        if (! $company) {
            return response()->json([
                'error' => ['code' => 'COMPANY_ACCESS_DENIED', 'message' => 'You do not have access to this company.'],
            ], 403);
        }

        $user->forceFill(['default_company_id' => $company->id])->save();

        return response()->json(['data' => ['active_company' => $company]]);
    }

    public function departments(): JsonResponse
    {
        return response()->json([
            'data' => Department::query()->orderBy('name')->get(),
        ]);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:32', 'alpha_dash'],
            'parent_id' => ['nullable', 'uuid'],
            'manager_user_id' => ['nullable', 'uuid'],
        ]);

        $company = $this->context->company();
        if (! $company) {
            return response()->json(['error' => ['code' => 'NO_COMPANY', 'message' => 'Active company required.']], 422);
        }

        $dept = Department::query()->create([
            ...$data,
            'code' => strtoupper($data['code']),
            'tenant_id' => $this->context->tenantId(),
            'company_id' => $company->id,
        ]);

        $this->audit->record(
            event: 'department.created',
            auditableType: 'department',
            auditableId: $dept->id,
            newValues: $dept->only(['name', 'code']),
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $dept], 201);
    }
}
