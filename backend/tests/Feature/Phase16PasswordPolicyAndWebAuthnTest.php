<?php

namespace Tests\Feature;

use App\Core\Tenancy\Models\Company;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase16PasswordPolicyAndWebAuthnTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    private function adminToken(string $password = 'Admin@123456'): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => $password,
        ])->assertOk()->json('data.token');
    }

    public function test_tenant_password_policy_enforces_user_creation_and_password_rotation_revokes_other_tokens(): void
    {
        $tokenA = $this->adminToken();
        $tokenB = $this->adminToken();
        $companyId = Company::query()->firstOrFail()->id;

        // Enforce strict password complexity policy for tenant
        $this->withToken($tokenA)->putJson('/api/v1/settings', [
            'group' => 'security',
            'key' => 'password_policy',
            'value' => [
                'min_length' => 12,
                'require_uppercase' => true,
                'require_number' => true,
                'require_special' => true,
            ],
            'scope' => 'tenant',
            'encrypt' => false,
        ])->assertOk();

        // Weak password rejected when creating IAM user
        $this->withToken($tokenA)->postJson('/api/v1/iam/users', [
            'name' => 'Weak Password User',
            'email' => 'weak@funaos.local',
            'password' => 'simplepass',
            'company_ids' => [$companyId],
        ])->assertStatus(422)->assertJsonPath('error.code', 'PASSWORD_POLICY_VIOLATION');

        // Self-service password rotation enforces complexity and revokes tokenB
        $this->withToken($tokenA)->postJson('/api/v1/auth/password', [
            'current_password' => 'Admin@123456',
            'new_password' => 'weak1234',
            'revoke_other_tokens' => true,
        ])->assertStatus(422)->assertJsonPath('error.code', 'PASSWORD_POLICY_VIOLATION');

        $this->withToken($tokenA)->postJson('/api/v1/auth/password', [
            'current_password' => 'Admin@123456',
            'new_password' => 'UltraStrong#2026!',
            'revoke_other_tokens' => true,
        ])->assertOk()->assertJsonPath('data.password_updated', true);

        // Previous session tokenB is revoked; tokenA remains valid and login works with new password
        $this->withToken($tokenB)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->adminToken('UltraStrong#2026!');
    }

    public function test_webauthn_passkey_challenge_verify_and_monotonic_replay_protection(): void
    {
        $token = $this->adminToken();

        $passkey = $this->withToken($token)->postJson('/api/v1/auth/passkeys', [
            'label' => 'Hardware YubiKey 5C',
            'credential_id' => 'cred-yk-001',
            'public_key_pem' => 'PEM_PUBLIC_KEY',
        ])->assertStatus(201)->json('data');

        $challenge1 = $this->withToken($token)->postJson('/api/v1/auth/passkeys/challenge')
            ->assertOk()
            ->json('data');

        $this->withToken($token)->postJson('/api/v1/auth/passkeys/verify', [
            'challenge_id' => $challenge1['challenge_id'],
            'credential_id' => $passkey['credential_id'],
            'sign_count' => 5,
        ])->assertOk()->assertJsonPath('data.sign_count', 5);

        // Single-use challenge cannot be replayed
        $this->withToken($token)->postJson('/api/v1/auth/passkeys/verify', [
            'challenge_id' => $challenge1['challenge_id'],
            'credential_id' => $passkey['credential_id'],
            'sign_count' => 6,
        ])->assertStatus(422)->assertJsonPath('error.code', 'PASSKEY_CHALLENGE_INVALID');

        // Fresh challenge with non-advancing sign_count triggers cloned/replay guard
        $challenge2 = $this->withToken($token)->postJson('/api/v1/auth/passkeys/challenge')->assertOk()->json('data');

        $this->withToken($token)->postJson('/api/v1/auth/passkeys/verify', [
            'challenge_id' => $challenge2['challenge_id'],
            'credential_id' => $passkey['credential_id'],
            'sign_count' => 4,
        ])->assertStatus(422)->assertJsonPath('error.code', 'PASSKEY_REPLAY_DETECTED');
    }
}
