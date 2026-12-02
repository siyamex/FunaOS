<?php

namespace App\Core\Tenancy\Middleware;

use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Company;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantAndCompany
{
    public function __construct(private readonly CompanyContext $context)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $tenant = $user->tenant()->first();
        if (! $tenant || ! $tenant->isActive()) {
            return response()->json([
                'error' => [
                    'code' => 'TENANT_INACTIVE',
                    'message' => 'Your organization tenant is suspended or inactive.',
                ],
            ], 403);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'error' => [
                    'code' => 'ACCOUNT_INACTIVE',
                    'message' => 'Your user account is not active.',
                ],
            ], 403);
        }

        $requestedCompanyId = $request->header('X-Company-Id') ?: $user->default_company_id;

        // Bind tenant first before querying company so BelongsToTenant scope applies cleanly.
        $this->context->set($tenant, null, $user);

        $company = null;
        if ($requestedCompanyId) {
            $company = Company::query()
                ->where('id', $requestedCompanyId)
                ->where('tenant_id', $tenant->id)
                ->where('is_active', true)
                ->first();

            if (! $company) {
                return response()->json([
                    'error' => [
                        'code' => 'COMPANY_NOT_FOUND',
                        'message' => 'Requested company does not exist in your tenant or is inactive.',
                    ],
                ], 403);
            }

            $isMember = $user->companies()
                ->where('companies.id', $company->id)
                ->exists();

            if (! $isMember) {
                return response()->json([
                    'error' => [
                        'code' => 'COMPANY_ACCESS_DENIED',
                        'message' => 'You do not have membership access to the requested company.',
                    ],
                ], 403);
            }
        } else {
            $company = $user->companies()
                ->where('companies.tenant_id', $tenant->id)
                ->where('companies.is_active', true)
                ->orderByDesc('company_user.is_default')
                ->first();
        }

        $this->context->set($tenant, $company, $user);

        try {
            return $next($request);
        } finally {
            $this->context->clear();
        }
    }
}
