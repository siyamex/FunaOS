<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Models\LoginHistory;
use App\Core\IAM\Services\PasswordPolicyService;
use App\Core\IAM\Services\PermissionEvaluator;
use App\Core\IAM\Services\TotpService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Settings\Services\SettingsService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\IpUtils;

class AuthController
{
    public function __construct(
        private readonly TotpService $totp,
        private readonly AuditLogService $audit,
        private readonly PermissionEvaluator $permissions,
        private readonly ModuleRegistry $modules,
        private readonly CompanyContext $context,
        private readonly SettingsService $settings,
        private readonly PasswordPolicyService $passwordPolicy,
    ) {
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'mfa_code' => ['nullable', 'string'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);

        $user = User::query()
            ->where('email', mb_strtolower($data['email']))
            ->first();

        if (! $user) {
            LoginHistory::query()->create([
                'email' => mb_strtolower($data['email']),
                'status' => 'failed',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'failure_reason' => 'user_not_found',
            ]);

            return response()->json([
                'error' => ['code' => 'INVALID_CREDENTIALS', 'message' => 'Invalid email or password.'],
            ], 401);
        }

        if ($user->isLocked()) {
            LoginHistory::query()->create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'email' => $user->email,
                'status' => 'locked',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'failure_reason' => 'account_locked',
            ]);

            return response()->json([
                'error' => [
                    'code' => 'ACCOUNT_LOCKED',
                    'message' => 'Account temporarily locked due to repeated failed attempts.',
                    'details' => ['locked_until' => $user->locked_until?->toIso8601String()],
                ],
            ], 423);
        }

        if (! Hash::check($data['password'], $user->password)) {
            $attempts = $user->failed_login_attempts + 1;
            $lockedUntil = $attempts >= 5 ? now()->addMinutes(15) : null;
            $user->forceFill([
                'failed_login_attempts' => $attempts,
                'locked_until' => $lockedUntil,
            ])->save();

            LoginHistory::query()->create([
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'email' => $user->email,
                'status' => $lockedUntil ? 'locked' : 'failed',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'failure_reason' => 'bad_password',
            ]);

            $this->audit->record(
                event: 'auth.login.failed',
                auditableType: 'user',
                auditableId: $user->id,
                metadata: ['attempts' => $attempts, 'locked' => $lockedUntil !== null],
                tenantId: $user->tenant_id,
                actor: $user,
                request: $request,
            );

            return response()->json([
                'error' => ['code' => 'INVALID_CREDENTIALS', 'message' => 'Invalid email or password.'],
            ], 401);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'error' => ['code' => 'ACCOUNT_INACTIVE', 'message' => 'Your user account is disabled.'],
            ], 403);
        }

        $allowedIpsSetting = $this->settings->getTenantSetting('security', 'allowed_ips', $user->tenant_id);
        if (filled($allowedIpsSetting)) {
            $allowlist = is_array($allowedIpsSetting)
                ? array_values(array_filter(array_map('trim', $allowedIpsSetting)))
                : array_values(array_filter(array_map('trim', explode(',', (string) $allowedIpsSetting))));

            if ($allowlist !== [] && ! IpUtils::checkIp((string) $request->ip(), $allowlist)) {
                LoginHistory::query()->create([
                    'tenant_id' => $user->tenant_id,
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'status' => 'blocked',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                    'failure_reason' => 'ip_restricted',
                ]);

                $this->audit->record(
                    event: 'auth.login.ip_blocked',
                    auditableType: 'user',
                    auditableId: $user->id,
                    metadata: ['ip_address' => $request->ip()],
                    tenantId: $user->tenant_id,
                    actor: $user,
                    request: $request,
                );

                return response()->json([
                    'error' => ['code' => 'IP_NOT_ALLOWED', 'message' => 'Sign-in is restricted from this IP address.'],
                ], 403);
            }
        }

        if ($user->mfa_enabled) {
            $code = $data['mfa_code'] ?? '';
            if ($code === '') {
                LoginHistory::query()->create([
                    'tenant_id' => $user->tenant_id,
                    'user_id' => $user->id,
                    'email' => $user->email,
                    'status' => 'mfa_required',
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);

                return response()->json([
                    'error' => [
                        'code' => 'MFA_REQUIRED',
                        'message' => 'Multi-factor authentication code is required.',
                    ],
                ], 428);
            }

            $validTotp = $user->mfa_secret && $this->totp->verifyCode($user->mfa_secret, $code);
            $validRecovery = false;
            if (! $validTotp && is_array($user->mfa_recovery_codes)) {
                $idx = array_search(strtoupper(trim($code)), $user->mfa_recovery_codes, true);
                if ($idx !== false) {
                    $validRecovery = true;
                    $codes = $user->mfa_recovery_codes;
                    unset($codes[$idx]);
                    $user->mfa_recovery_codes = array_values($codes);
                }
            }

            if (! $validTotp && ! $validRecovery) {
                $this->audit->record(
                    event: 'auth.mfa.failed',
                    auditableType: 'user',
                    auditableId: $user->id,
                    tenantId: $user->tenant_id,
                    actor: $user,
                    request: $request,
                );

                return response()->json([
                    'error' => ['code' => 'INVALID_MFA_CODE', 'message' => 'Invalid MFA verification code.'],
                ], 401);
            }
        }

        $user->forceFill([
            'failed_login_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        $token = $user->createToken($data['device_name'] ?? 'web-session')->plainTextToken;

        LoginHistory::query()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'email' => $user->email,
            'status' => 'success',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        $this->audit->record(
            event: 'auth.login.success',
            auditableType: 'user',
            auditableId: $user->id,
            tenantId: $user->tenant_id,
            companyId: $user->default_company_id,
            actor: $user,
            request: $request,
        );

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'locale' => $user->locale,
                    'timezone' => $user->timezone,
                    'mfa_enabled' => $user->mfa_enabled,
                    'default_company_id' => $user->default_company_id,
                ],
            ],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        $this->audit->record(
            event: 'auth.logout',
            auditableType: 'user',
            auditableId: $user->id,
            actor: $user,
            request: $request,
        );

        return response()->json(['data' => ['logged_out' => true]]);
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $company = $this->context->company();
        $resolved = $this->permissions->resolveFor($user, $company);

        return response()->json([
            'data' => [
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'locale' => $user->locale,
                    'timezone' => $user->timezone,
                    'mfa_enabled' => $user->mfa_enabled,
                    'default_company_id' => $user->default_company_id,
                    'last_login_at' => $user->last_login_at?->toIso8601String(),
                ],
                'active_company' => $company,
                'companies' => $user->companies()->where('is_active', true)->get(),
                'permissions' => $resolved['permission_keys'],
            ],
        ]);
    }

    public function setupMfa(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secret = $this->totp->generateSecret();
        $recoveryCodes = $this->totp->generateRecoveryCodes();

        $user->forceFill([
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => $recoveryCodes,
        ])->save();

        return response()->json([
            'data' => [
                'secret' => $secret,
                'otpauth_uri' => $this->totp->provisioningUri('FunaOS', $user->email, $secret),
                'recovery_codes' => $recoveryCodes,
            ],
        ]);
    }

    public function confirmMfa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! $user->mfa_secret || ! $this->totp->verifyCode($user->mfa_secret, $data['code'])) {
            return response()->json([
                'error' => ['code' => 'INVALID_MFA_CODE', 'message' => 'Verification code did not match.'],
            ], 422);
        }

        $user->forceFill(['mfa_enabled' => true])->save();

        $this->audit->record(
            event: 'auth.mfa.enabled',
            auditableType: 'user',
            auditableId: $user->id,
            actor: $user,
            request: $request,
        );

        return response()->json(['data' => ['mfa_enabled' => true]]);
    }

    public function disableMfa(Request $request): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'error' => ['code' => 'INVALID_PASSWORD', 'message' => 'Current password is incorrect.'],
            ], 422);
        }

        $user->forceFill([
            'mfa_enabled' => false,
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
        ])->save();

        $this->audit->record(
            event: 'auth.mfa.disabled',
            auditableType: 'user',
            auditableId: $user->id,
            actor: $user,
            request: $request,
        );

        return response()->json(['data' => ['mfa_enabled' => false]]);
    }

    public function tokens(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $user->tokens()->orderByDesc('id')->get(['id', 'name', 'abilities', 'last_used_at', 'expires_at', 'created_at']),
        ]);
    }

    public function createToken(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'abilities' => ['nullable', 'array'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $token = $user->createToken($data['name'], $data['abilities'] ?? ['*']);

        $this->audit->record(
            event: 'auth.token.created',
            auditableType: 'personal_access_token',
            auditableId: (string) $token->accessToken->id,
            newValues: ['name' => $data['name']],
            actor: $user,
            request: $request,
        );

        return response()->json([
            'data' => [
                'id' => $token->accessToken->id,
                'name' => $token->accessToken->name,
                'plain_text_token' => $token->plainTextToken,
            ],
        ], 201);
    }

    public function revokeToken(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $deleted = $user->tokens()->where('id', $id)->delete();

        if (! $deleted) {
            return response()->json(['error' => ['code' => 'NOT_FOUND', 'message' => 'Token not found.']], 404);
        }

        $this->audit->record(
            event: 'auth.token.revoked',
            auditableType: 'personal_access_token',
            auditableId: (string) $id,
            actor: $user,
            request: $request,
        );

        return response()->json(['data' => ['revoked' => true]]);
    }

    public function changePassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'new_password' => ['required', 'string'],
            'revoke_other_tokens' => ['boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        if (! Hash::check($data['current_password'], $user->password)) {
            return response()->json([
                'error' => ['code' => 'INVALID_PASSWORD', 'message' => 'Current password is incorrect.'],
            ], 422);
        }

        $this->passwordPolicy->assertValid($data['new_password'], $user->tenant_id);

        $user->forceFill(['password' => Hash::make($data['new_password'])])->save();

        $revokedCount = 0;
        if ($data['revoke_other_tokens'] ?? true) {
            $currentTokenId = $user->currentAccessToken()?->id;
            $revokedCount = $user->tokens()
                ->when($currentTokenId !== null, fn ($q) => $q->where('id', '!=', $currentTokenId))
                ->delete();
        }

        $this->audit->record(
            event: 'auth.password.changed',
            auditableType: 'user',
            auditableId: $user->id,
            newValues: ['revoked_other_tokens' => $revokedCount],
            tenantId: $user->tenant_id,
            actor: $user,
            request: $request,
        );

        return response()->json([
            'data' => [
                'password_updated' => true,
                'revoked_other_tokens' => $revokedCount,
            ],
        ]);
    }
}
