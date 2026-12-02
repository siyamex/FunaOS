<?php

namespace App\Core\IAM\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Models\PasskeyCredential;
use App\Core\IAM\Models\SsoProvider;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class EnterpriseAuthController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly AuditLogService $audit,
    ) {}

    public function listSso(): JsonResponse
    {
        return response()->json([
            'data' => SsoProvider::query()->orderBy('name')->get(),
        ]);
    }

    public function storeSso(Request $request): JsonResponse
    {
        $data = $request->validate([
            'protocol' => ['required', 'in:oidc,saml,google,microsoft'],
            'name' => ['required', 'string', 'max:120'],
            'client_id' => ['nullable', 'string', 'max:255'],
            'client_secret' => ['nullable', 'string'],
            'discovery_url' => ['nullable', 'url'],
            'auto_provision_users' => ['boolean'],
        ]);

        $sso = SsoProvider::query()->create([
            'tenant_id' => $this->context->tenantId(),
            'protocol' => $data['protocol'],
            'name' => $data['name'],
            'client_id' => $data['client_id'] ?? null,
            'client_secret_encrypted' => $data['client_secret'] ?? null,
            'discovery_url' => $data['discovery_url'] ?? null,
            'auto_provision_users' => $data['auto_provision_users'] ?? false,
            'is_active' => true,
        ]);

        $this->audit->record('iam.sso.configured', 'sso_provider', $sso->id, null, ['protocol' => $sso->protocol, 'name' => $sso->name]);

        return response()->json(['data' => $sso], 201);
    }

    public function listPasskeys(Request $request): JsonResponse
    {
        return response()->json([
            'data' => PasskeyCredential::query()
                ->where('user_id', $request->user()->id)
                ->orderByDesc('created_at')
                ->get(['id', 'label', 'credential_id', 'sign_count', 'last_used_at', 'created_at']),
        ]);
    }

    public function registerPasskey(Request $request): JsonResponse
    {
        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'credential_id' => ['nullable', 'string', 'max:255'],
            'public_key_pem' => ['required', 'string'],
        ]);

        $cred = PasskeyCredential::query()->create([
            'user_id' => $request->user()->id,
            'label' => $data['label'],
            'credential_id' => $data['credential_id'] ?? Str::random(40),
            'public_key_pem' => $data['public_key_pem'],
            'sign_count' => 0,
        ]);

        $this->audit->record('auth.passkey.registered', 'passkey_credential', $cred->id, null, ['label' => $cred->label]);

        return response()->json(['data' => $cred], 201);
    }

    public function passkeyChallenge(Request $request): JsonResponse
    {
        $user = $request->user();
        $challengeBytes = random_bytes(32);
        $challenge = rtrim(strtr(base64_encode($challengeBytes), '+/', '-_'), '=');
        $challengeId = (string) Str::uuid();

        Cache::put("passkey_challenge:{$user->id}:{$challengeId}", $challenge, now()->addMinutes(5));

        $rpHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $credentials = PasskeyCredential::query()
            ->where('user_id', $user->id)
            ->pluck('credential_id')
            ->map(fn (string $id) => ['type' => 'public-key', 'id' => $id])
            ->values();

        return response()->json([
            'data' => [
                'challenge_id' => $challengeId,
                'challenge' => $challenge,
                'timeout' => 60000,
                'rp' => ['name' => config('app.name', 'FunaOS'), 'id' => $rpHost],
                'user' => ['id' => $user->id, 'name' => $user->email, 'displayName' => $user->name],
                'allowCredentials' => $credentials,
            ],
        ]);
    }

    public function passkeyVerify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'challenge_id' => ['required', 'string'],
            'credential_id' => ['required', 'string'],
            'sign_count' => ['required', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        $challenge = Cache::pull("passkey_challenge:{$user->id}:{$data['challenge_id']}");
        if (! $challenge) {
            return response()->json([
                'error' => ['code' => 'PASSKEY_CHALLENGE_INVALID', 'message' => 'Passkey challenge expired or already used.'],
            ], 422);
        }

        $cred = PasskeyCredential::query()
            ->where('user_id', $user->id)
            ->where('credential_id', $data['credential_id'])
            ->firstOrFail();

        if ($cred->sign_count > 0 && (int) $data['sign_count'] <= $cred->sign_count) {
            return response()->json([
                'error' => ['code' => 'PASSKEY_REPLAY_DETECTED', 'message' => 'Passkey signature counter did not advance monotonically.'],
            ], 422);
        }

        $cred->update([
            'sign_count' => (int) $data['sign_count'],
            'last_used_at' => now(),
        ]);

        $this->audit->record('auth.passkey.verified', 'passkey_credential', $cred->id, null, ['sign_count' => $cred->sign_count]);

        return response()->json([
            'data' => [
                'verified' => true,
                'credential_id' => $cred->credential_id,
                'sign_count' => $cred->sign_count,
            ],
        ]);
    }

    public function ssoRedirect(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'redirect_uri' => ['nullable', 'url'],
        ]);

        $sso = SsoProvider::query()->where('is_active', true)->findOrFail($id);
        $redirectUri = $data['redirect_uri'] ?? (rtrim((string) config('app.url'), '/') . "/api/v1/auth/sso/{$sso->id}/callback");
        $state = Str::random(40);

        Cache::put("sso_state:{$state}", [
            'provider_id' => $sso->id,
            'tenant_id' => $sso->tenant_id,
            'redirect_uri' => $redirectUri,
        ], now()->addMinutes(10));

        $authEndpoint = match ($sso->protocol) {
            'google' => 'https://accounts.google.com/o/oauth2/v2/auth',
            'microsoft' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
            default => '',
        };

        if ($sso->discovery_url) {
            $resp = Http::timeout(5)->get($sso->discovery_url);
            if ($resp->successful() && filled($resp->json('authorization_endpoint'))) {
                $authEndpoint = (string) $resp->json('authorization_endpoint');
            }
        }

        if ($authEndpoint === '') {
            return response()->json(['message' => 'SSO provider authorization endpoint is not configured'], 422);
        }

        $query = http_build_query([
            'client_id' => $sso->client_id ?? '',
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
        ]);

        return response()->json([
            'data' => [
                'authorize_url' => $authEndpoint . (str_contains($authEndpoint, '?') ? '&' : '?') . $query,
                'state' => $state,
                'provider' => ['id' => $sso->id, 'name' => $sso->name, 'protocol' => $sso->protocol],
            ],
        ]);
    }

    public function ssoCallback(Request $request, string $id): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string'],
            'state' => ['required', 'string'],
        ]);

        $statePayload = Cache::pull("sso_state:{$data['state']}");
        if (! is_array($statePayload) || ($statePayload['provider_id'] ?? null) !== $id) {
            return response()->json(['message' => 'Invalid or expired SSO state'], 422);
        }

        $sso = SsoProvider::query()->where('is_active', true)->findOrFail($id);

        $tokenEndpoint = match ($sso->protocol) {
            'google' => 'https://oauth2.googleapis.com/token',
            'microsoft' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
            default => '',
        };
        $userinfoEndpoint = match ($sso->protocol) {
            'google' => 'https://openidconnect.googleapis.com/v1/userinfo',
            'microsoft' => 'https://graph.microsoft.com/oidc/userinfo',
            default => '',
        };

        if ($sso->discovery_url) {
            $discovery = Http::timeout(5)->get($sso->discovery_url);
            if ($discovery->successful()) {
                $tokenEndpoint = (string) ($discovery->json('token_endpoint') ?: $tokenEndpoint);
                $userinfoEndpoint = (string) ($discovery->json('userinfo_endpoint') ?: $userinfoEndpoint);
            }
        }

        if ($tokenEndpoint === '') {
            return response()->json(['message' => 'SSO token endpoint is not configured'], 422);
        }

        $tokenResp = Http::asForm()->timeout(5)->post($tokenEndpoint, [
            'grant_type' => 'authorization_code',
            'code' => $data['code'],
            'redirect_uri' => $statePayload['redirect_uri'],
            'client_id' => $sso->client_id ?? '',
            'client_secret' => $sso->client_secret_encrypted ?? '',
        ]);

        if (! $tokenResp->successful()) {
            return response()->json(['message' => 'SSO token exchange failed'], 422);
        }

        $email = $tokenResp->json('email');
        $name = $tokenResp->json('name');

        if (blank($email) && $userinfoEndpoint !== '' && filled($tokenResp->json('access_token'))) {
            $userResp = Http::withToken((string) $tokenResp->json('access_token'))
                ->timeout(5)
                ->get($userinfoEndpoint);
            if ($userResp->successful()) {
                $email = $userResp->json('email');
                $name = $userResp->json('name') ?? $name;
            }
        }

        if (blank($email)) {
            return response()->json(['message' => 'SSO identity did not include an email address'], 422);
        }

        $user = User::query()
            ->where('tenant_id', $sso->tenant_id)
            ->where('email', (string) $email)
            ->first();

        if (! $user) {
            if (! $sso->auto_provision_users) {
                return response()->json(['message' => 'User is not provisioned for this tenant'], 403);
            }
            $user = User::query()->create([
                'tenant_id' => $sso->tenant_id,
                'name' => (string) ($name ?: Str::before((string) $email, '@')),
                'email' => (string) $email,
                'password' => Hash::make(Str::random(40)),
                'status' => 'active',
            ]);
        }

        $token = $user->createToken('sso-' . $sso->protocol)->plainTextToken;
        $this->audit->record('auth.sso.login', 'user', $user->id, null, ['provider_id' => $sso->id], [], $sso->tenant_id, null, $user, $request);

        return response()->json([
            'data' => [
                'token' => $token,
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'tenant_id' => $user->tenant_id],
            ],
        ]);
    }
}
