<?php

namespace Tests\Feature;

use App\Core\Tenancy\Models\Company;
use App\Modules\Contacts\Models\Contact;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_security_headers_are_applied_to_api_responses(): void
    {
        $res = $this->getJson('/api/v1/health')->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'DENY');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_idor_cross_company_isolation_on_business_records(): void
    {
        $hq = Company::query()->withoutGlobalScopes()->where('code', 'ACME-HQ')->firstOrFail();
        $mv = Company::query()->withoutGlobalScopes()->where('code', 'ACME-MV')->firstOrFail();

        $hqContact = Contact::query()->withoutGlobalScopes()->where('company_id', $hq->id)->firstOrFail();

        // Admin switches to ACME-MV and attempts to update ACME-HQ's contact by ID -> must return 404
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $this->withToken($adminToken)
            ->withHeader('X-Company-Id', $mv->id)
            ->patchJson("/api/v1/contacts/{$hqContact->id}", ['name' => 'Cross Company Hijack'])
            ->assertStatus(404);
    }

    public function test_sql_injection_payload_in_search_is_safely_parameterized(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $this->withToken($adminToken)
            ->getJson('/api/v1/search?q=' . urlencode("' OR 1=1; DROP TABLE users;--"))
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_sso_secret_masking_passkey_registration_and_llm_provider_http_bridge(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $sso = $this->withToken($adminToken)->postJson('/api/v1/iam/sso', [
            'protocol' => 'google',
            'name' => 'Google Workspace SSO',
            'client_id' => 'google-client-123',
            'client_secret' => 'super-secret-oauth-token',
        ])->assertStatus(201)->json('data');

        $this->assertArrayNotHasKey('client_secret_encrypted', $sso);

        $this->withToken($adminToken)->postJson('/api/v1/auth/passkeys', [
            'label' => 'MacBook TouchID',
            'public_key_pem' => '-----BEGIN PUBLIC KEY-----TEST-----END PUBLIC KEY-----',
        ])->assertStatus(201)->assertJsonPath('data.label', 'MacBook TouchID');

        // Verify live external LLM HTTP bridge with Http::fake()
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'FunaOS AI ready for Acme Global HQ.']]]]],
            ], 200),
        ]);

        $this->withToken($adminToken)->postJson('/api/v1/ai/providers', [
            'provider' => 'gemini',
            'model_name' => 'gemini-2.5-pro',
            'api_key' => 'AIzaFakeTestKey',
        ])->assertStatus(201);

        $this->withToken($adminToken)->postJson('/api/v1/ai/prompt', [
            'prompt' => 'Say hello to the executive team',
        ])->assertOk()
            ->assertJsonPath('data.tool_name', 'llm:gemini')
            ->assertJsonPath('data.result_payload.summary', 'FunaOS AI ready for Acme Global HQ.');
    }
}
