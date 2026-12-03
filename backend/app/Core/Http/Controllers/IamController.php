<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Models\Permission;
use App\Core\IAM\Models\Role;
use App\Core\IAM\Models\UserPermissionOverride;
use App\Core\IAM\Models\UserRoleAssignment;
use App\Core\IAM\Services\PasswordPolicyService;
use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\Shared\CsvExport;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use App\Modules\Saas\Models\SaasSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IamController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly PermissionEvaluator $evaluator,
        private readonly AuditLogService $audit,
        private readonly PasswordPolicyService $passwordPolicy,
    ) {}

    public function users(Request $request): JsonResponse
    {
        $tenantId = $this->context->tenantId();
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->where('tenant_id', $tenantId)
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.$q.'%';
                $query->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->with(['companies:id,name,code'])
            ->orderBy('name')
            ->get()
            ->map(function (User $u) {
                $assignments = UserRoleAssignment::query()
                    ->with('role:id,name,slug')
                    ->where('user_id', $u->id)
                    ->get();

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'status' => $u->status,
                    'locale' => $u->locale,
                    'timezone' => $u->timezone,
                    'mfa_enabled' => $u->mfa_enabled,
                    'default_company_id' => $u->default_company_id,
                    'last_login_at' => $u->last_login_at?->toIso8601String(),
                    'companies' => $u->companies,
                    'role_assignments' => $assignments->map(fn ($a) => [
                        'id' => $a->id,
                        'role_id' => $a->role_id,
                        'role_name' => $a->role?->name,
                        'role_slug' => $a->role?->slug,
                        'company_id' => $a->company_id,
                    ]),
                ];
            });

        return response()->json(['data' => $users]);
    }

    public function exportUsersCsv(Request $request): StreamedResponse
    {
        $tenantId = $this->context->tenantId();
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->where('tenant_id', $tenantId)
            ->when($q !== '', function ($query) use ($q) {
                $like = '%'.$q.'%';
                $query->where(fn ($sub) => $sub->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->with(['companies:id,name,code'])
            ->orderBy('name')
            ->get();

        $rows = $users->map(function (User $u) {
            $roles = UserRoleAssignment::query()
                ->with('role:id,name')
                ->where('user_id', $u->id)
                ->get()
                ->pluck('role.name')
                ->filter()
                ->unique()
                ->implode(', ');

            return [
                $u->name,
                $u->email,
                $u->status,
                $u->mfa_enabled ? 'Yes' : 'No',
                $u->companies->pluck('code')->implode(', '),
                $roles,
                $u->last_login_at?->toIso8601String() ?? '',
            ];
        })->all();

        $this->audit->record(
            event: 'iam.users.exported',
            auditableType: 'user',
            auditableId: $tenantId,
            newValues: ['row_count' => count($rows)],
            actor: $request->user(),
            request: $request,
        );

        return CsvExport::streamDownload(
            'iam-users-access-matrix-'.now()->format('Y-m-d').'.csv',
            ['Name', 'Email', 'Status', 'MFA Enabled', 'Companies', 'Assigned Roles', 'Last Login At'],
            $rows,
        );
    }

    public function createUser(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
            'company_ids' => ['required', 'array', 'min:1'],
            'company_ids.*' => ['uuid'],
            'role_id' => ['nullable', 'uuid'],
            'locale' => ['nullable', 'string', 'max:16'],
            'timezone' => ['nullable', 'string', 'max:64'],
        ]);

        $tenantId = $this->context->tenantId();
        $email = mb_strtolower($data['email']);

        $subscription = SaasSubscription::query()->where('tenant_id', $tenantId)->first();
        if ($subscription && $subscription->max_users > 0) {
            $currentUsers = User::query()->where('tenant_id', $tenantId)->count();
            if ($currentUsers >= $subscription->max_users) {
                return response()->json([
                    'error' => [
                        'code' => 'QUOTA_EXCEEDED',
                        'message' => "Plan user quota ({$subscription->max_users}) reached. Upgrade plan to add more users.",
                    ],
                ], 422);
            }
        }

        $this->passwordPolicy->assertValid($data['password'], $tenantId);

        if (User::query()->where('tenant_id', $tenantId)->where('email', $email)->exists()) {
            return response()->json([
                'error' => ['code' => 'EMAIL_EXISTS', 'message' => 'A user with this email already exists in the tenant.'],
            ], 422);
        }

        $companies = Company::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $data['company_ids'])
            ->get();

        if ($companies->isEmpty()) {
            return response()->json([
                'error' => ['code' => 'INVALID_COMPANIES', 'message' => 'At least one valid company in the tenant is required.'],
            ], 422);
        }

        $user = DB::transaction(function () use ($data, $tenantId, $email, $companies) {
            $user = User::query()->create([
                'tenant_id' => $tenantId,
                'default_company_id' => $companies->first()->id,
                'name' => $data['name'],
                'email' => $email,
                'password' => $data['password'],
                'locale' => $data['locale'] ?? 'en',
                'timezone' => $data['timezone'] ?? 'UTC',
                'status' => 'active',
            ]);

            foreach ($companies as $index => $company) {
                $user->companies()->attach($company->id, [
                    'is_default' => $index === 0,
                    'joined_at' => now(),
                ]);
            }

            if (! empty($data['role_id'])) {
                $role = Role::query()->where('tenant_id', $tenantId)->findOrFail($data['role_id']);
                UserRoleAssignment::query()->create([
                    'user_id' => $user->id,
                    'role_id' => $role->id,
                    'company_id' => null,
                ]);
            }

            return $user;
        });

        $this->audit->record(
            event: 'iam.user.created',
            auditableType: 'user',
            auditableId: $user->id,
            newValues: ['name' => $user->name, 'email' => $user->email, 'companies' => $companies->pluck('id')->all()],
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $user->load('companies:id,name,code')], 201);
    }

    public function updateUser(Request $request, string $id): JsonResponse
    {
        $tenantId = $this->context->tenantId();
        $user = User::query()->where('tenant_id', $tenantId)->findOrFail($id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'status' => ['sometimes', 'in:active,disabled,locked'],
            'locale' => ['sometimes', 'string', 'max:16'],
            'timezone' => ['sometimes', 'string', 'max:64'],
            'company_ids' => ['sometimes', 'array', 'min:1'],
            'company_ids.*' => ['uuid'],
        ]);

        $old = $user->only(['name', 'status', 'locale', 'timezone']);
        $user->update(collect($data)->except(['company_ids'])->all());

        if (isset($data['company_ids'])) {
            $validIds = Company::query()
                ->where('tenant_id', $tenantId)
                ->whereIn('id', $data['company_ids'])
                ->pluck('id')
                ->all();
            $syncData = [];
            foreach ($validIds as $idx => $cid) {
                $syncData[$cid] = ['is_default' => $idx === 0, 'joined_at' => now()];
            }
            $user->companies()->sync($syncData);
            if (! in_array($user->default_company_id, $validIds, true) && $validIds !== []) {
                $user->update(['default_company_id' => $validIds[0]]);
            }
        }

        $this->audit->record(
            event: 'iam.user.updated',
            auditableType: 'user',
            auditableId: $user->id,
            oldValues: $old,
            newValues: $data,
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $user->fresh()->load('companies:id,name,code')]);
    }

    public function assignRole(Request $request, string $id): JsonResponse
    {
        $tenantId = $this->context->tenantId();
        $user = User::query()->where('tenant_id', $tenantId)->findOrFail($id);

        $data = $request->validate([
            'role_ids' => ['required', 'array'],
            'role_ids.*' => ['uuid'],
            'company_id' => ['nullable', 'uuid'],
        ]);

        $companyId = $data['company_id'] ?? null;
        if ($companyId) {
            Company::query()->where('tenant_id', $tenantId)->findOrFail($companyId);
        }

        $validRoleIds = Role::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $data['role_ids'])
            ->pluck('id')
            ->all();

        DB::transaction(function () use ($user, $companyId, $validRoleIds) {
            UserRoleAssignment::query()
                ->where('user_id', $user->id)
                ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))
                ->delete();

            foreach ($validRoleIds as $roleId) {
                UserRoleAssignment::query()->create([
                    'user_id' => $user->id,
                    'role_id' => $roleId,
                    'company_id' => $companyId,
                ]);
            }
        });

        $this->audit->record(
            event: 'iam.user.roles_updated',
            auditableType: 'user',
            auditableId: $user->id,
            newValues: ['role_ids' => $validRoleIds, 'company_id' => $companyId],
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => ['assigned_role_ids' => $validRoleIds]]);
    }

    public function setOverride(Request $request, string $id): JsonResponse
    {
        $tenantId = $this->context->tenantId();
        $user = User::query()->where('tenant_id', $tenantId)->findOrFail($id);

        $data = $request->validate([
            'permission_key' => ['required', 'string', 'exists:permissions,key'],
            'effect' => ['required', 'in:allow,deny,clear'],
            'scope' => ['nullable', 'in:own,department,company,all'],
            'company_id' => ['nullable', 'uuid'],
            'field_rules' => ['nullable', 'array'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $permission = Permission::query()->where('key', $data['permission_key'])->firstOrFail();
        $companyId = $data['company_id'] ?? null;

        if ($data['effect'] === 'clear') {
            UserPermissionOverride::query()
                ->where('user_id', $user->id)
                ->where('permission_id', $permission->id)
                ->when($companyId === null, fn ($q) => $q->whereNull('company_id'), fn ($q) => $q->where('company_id', $companyId))
                ->delete();
        } else {
            UserPermissionOverride::query()->updateOrCreate(
                [
                    'user_id' => $user->id,
                    'company_id' => $companyId,
                    'permission_id' => $permission->id,
                ],
                [
                    'effect' => $data['effect'],
                    'scope' => $data['scope'] ?? 'company',
                    'field_rules' => $data['field_rules'] ?? ['hidden' => [], 'readonly' => []],
                    'reason' => $data['reason'] ?? null,
                ],
            );
        }

        $this->audit->record(
            event: 'iam.user.override_updated',
            auditableType: 'user',
            auditableId: $user->id,
            newValues: $data,
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => ['updated' => true]]);
    }

    public function roles(): JsonResponse
    {
        $roles = Role::query()
            ->with(['parentRole:id,name,slug', 'permissions:id,key,module_slug,description'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $roles]);
    }

    public function exportRolesCsv(Request $request): StreamedResponse
    {
        $roles = Role::query()
            ->with(['parentRole:id,name,slug', 'permissions:id,key,module_slug'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();

        $rows = $roles->map(fn (Role $r) => [
            $r->name,
            $r->slug,
            $r->is_system ? 'Yes' : 'No',
            $r->parentRole?->name ?? '',
            (string) $r->permissions->count(),
            $r->permissions->pluck('key')->implode(', '),
        ])->all();

        $this->audit->record(
            event: 'iam.roles.exported',
            auditableType: 'role',
            auditableId: $this->context->tenantId(),
            newValues: ['row_count' => count($rows)],
            actor: $request->user(),
            request: $request,
        );

        return CsvExport::streamDownload(
            'iam-roles-matrix-'.now()->format('Y-m-d').'.csv',
            ['Role Name', 'Slug', 'System Role', 'Parent Role', 'Direct Permissions Count', 'Permission Keys'],
            $rows,
        );
    }

    public function createRole(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:64'],
            'description' => ['nullable', 'string', 'max:255'],
            'parent_role_id' => ['nullable', 'uuid'],
            'permissions' => ['array'],
            'permissions.*.key' => ['required', 'string', 'exists:permissions,key'],
            'permissions.*.scope' => ['nullable', 'in:own,department,company,all'],
            'permissions.*.field_rules' => ['nullable', 'array'],
        ]);

        $tenantId = $this->context->tenantId();
        $slug = Str::slug($data['slug'] ?? $data['name']);

        if (Role::query()->where('tenant_id', $tenantId)->where('slug', $slug)->exists()) {
            return response()->json([
                'error' => ['code' => 'ROLE_EXISTS', 'message' => 'A role with this slug already exists.'],
            ], 422);
        }

        $role = DB::transaction(function () use ($data, $tenantId, $slug) {
            $role = Role::query()->create([
                'tenant_id' => $tenantId,
                'parent_role_id' => $data['parent_role_id'] ?? null,
                'slug' => $slug,
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);

            $this->syncRolePermissions($role, $data['permissions'] ?? []);

            return $role;
        });

        $this->audit->record(
            event: 'iam.role.created',
            auditableType: 'role',
            auditableId: $role->id,
            newValues: ['name' => $role->name, 'slug' => $role->slug],
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $role->load('permissions')], 201);
    }

    public function updateRole(Request $request, string $id): JsonResponse
    {
        $role = Role::query()->findOrFail($id);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'parent_role_id' => ['nullable', 'uuid'],
            'permissions' => ['sometimes', 'array'],
            'permissions.*.key' => ['required', 'string', 'exists:permissions,key'],
            'permissions.*.scope' => ['nullable', 'in:own,department,company,all'],
            'permissions.*.field_rules' => ['nullable', 'array'],
        ]);

        if (! empty($data['parent_role_id']) && $data['parent_role_id'] === $role->id) {
            return response()->json([
                'error' => ['code' => 'INVALID_PARENT', 'message' => 'A role cannot inherit from itself.'],
            ], 422);
        }

        $old = ['name' => $role->name, 'permissions' => $role->permissions()->pluck('key')->all()];

        DB::transaction(function () use ($role, $data) {
            $role->update(collect($data)->only(['name', 'description', 'parent_role_id'])->all());
            if (array_key_exists('permissions', $data)) {
                $this->syncRolePermissions($role, $data['permissions']);
            }
        });

        $this->audit->record(
            event: 'iam.role.updated',
            auditableType: 'role',
            auditableId: $role->id,
            oldValues: $old,
            newValues: $data,
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $role->fresh()->load(['parentRole:id,name,slug', 'permissions'])]);
    }

    public function permissions(): JsonResponse
    {
        return response()->json([
            'data' => Permission::query()->orderBy('module_slug')->orderBy('key')->get(),
        ]);
    }

    public function simulate(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'uuid'],
            'company_id' => ['nullable', 'uuid'],
        ]);

        $tenantId = $this->context->tenantId();
        $targetUser = User::query()->where('tenant_id', $tenantId)->findOrFail($data['user_id']);
        $company = ! empty($data['company_id'])
            ? Company::query()->where('tenant_id', $tenantId)->findOrFail($data['company_id'])
            : $this->context->company();

        $simulation = $this->evaluator->simulate($targetUser, $company);

        $this->audit->record(
            event: 'iam.permission.simulated',
            auditableType: 'user',
            auditableId: $targetUser->id,
            metadata: ['company_id' => $company?->id],
            actor: $request->user(),
            request: $request,
        );

        return response()->json(['data' => $simulation]);
    }

    private function syncRolePermissions(Role $role, array $items): void
    {
        $keys = array_column($items, 'key');
        $permMap = Permission::query()->whereIn('key', $keys)->pluck('id', 'key');

        $sync = [];
        foreach ($items as $item) {
            $permId = $permMap[$item['key']] ?? null;
            if ($permId) {
                $sync[$permId] = [
                    'scope' => $item['scope'] ?? 'company',
                    'field_rules' => json_encode($item['field_rules'] ?? ['hidden' => [], 'readonly' => []]),
                ];
            }
        }

        $role->permissions()->sync($sync);
    }
}
