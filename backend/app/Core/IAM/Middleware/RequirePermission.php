<?php

namespace App\Core\IAM\Middleware;

use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\Tenancy\CompanyContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePermission
{
    public function __construct(
        private readonly PermissionEvaluator $evaluator,
        private readonly CompanyContext $context,
    ) {
    }

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json([
                'error' => ['code' => 'UNAUTHENTICATED', 'message' => 'Authentication required.'],
            ], 401);
        }

        if (! $this->evaluator->can($user, $permission, $this->context->company())) {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => "Missing required permission: {$permission}",
                ],
            ], 403);
        }

        return $next($request);
    }
}
