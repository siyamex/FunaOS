<?php

namespace Tests\Feature;

use App\Core\IAM\Services\TotpService;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndMfaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_login_lockout_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'admin@funaos.local',
                'password' => 'WrongPassword',
            ])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'WrongPassword',
        ])->assertStatus(401);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertStatus(423)
            ->assertJsonPath('error.code', 'ACCOUNT_LOCKED');
    }

    public function test_totp_mfa_enrollment_challenge_and_api_tokens(): void
    {
        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk();

        $token = $login->json('data.token');

        $setup = $this->withToken($token)
            ->postJson('/api/v1/auth/mfa/setup')
            ->assertOk();

        $secret = $setup->json('data.secret');
        $recovery = $setup->json('data.recovery_codes.0');

        /** @var TotpService $totp */
        $totp = app(TotpService::class);
        $validCode = $totp->codeAtSlice($secret, (int) floor(time() / 30));

        $this->withToken($token)
            ->postJson('/api/v1/auth/mfa/confirm', ['code' => $validCode])
            ->assertOk()
            ->assertJsonPath('data.mfa_enabled', true);

        // Login without MFA code must prompt 428
        $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertStatus(428)
            ->assertJsonPath('error.code', 'MFA_REQUIRED');

        // Login with recovery code succeeds and consumes the recovery code
        $mfaLogin = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
            'mfa_code' => $recovery,
        ])->assertOk();

        $secondToken = $mfaLogin->json('data.token');

        // Create and revoke personal access token
        $pat = $this->withToken($secondToken)
            ->postJson('/api/v1/auth/tokens', ['name' => 'CI Integration'])
            ->assertStatus(201);

        $patId = $pat->json('data.id');
        $this->withToken($secondToken)
            ->deleteJson("/api/v1/auth/tokens/{$patId}")
            ->assertOk();

        // Ensure mfa_secret is never leaked on /auth/me
        $me = $this->withToken($secondToken)->getJson('/api/v1/auth/me')->assertOk();
        $this->assertArrayNotHasKey('mfa_secret', $me->json('data.user'));
        $this->assertTrue(User::where('email', 'admin@funaos.local')->first()->mfa_enabled);
    }
}
