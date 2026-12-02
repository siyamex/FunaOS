<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use App\Models\User;
use App\Modules\Accounting\Services\AccountingService;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase10CompletePlatformTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');
    }

    public function test_marketing_consent_unsubscribe_and_campaign_dispatch(): void
    {
        $token = $this->adminToken();

        $list = $this->withToken($token)->postJson('/api/v1/marketing/lists', [
            'name' => 'VIP Enterprise Buyers',
            'description' => 'Opted-in buyers list',
        ])->assertStatus(201)->json('data');

        $subA = $this->withToken($token)->postJson("/api/v1/marketing/lists/{$list['id']}/subscribers", [
            'email' => 'alice@buyer.test',
            'full_name' => 'Alice Buyer',
            'consented' => true,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/marketing/lists/{$list['id']}/subscribers", [
            'email' => 'bob@buyer.test',
            'full_name' => 'Bob Buyer',
            'consented' => true,
        ])->assertStatus(201);

        $this->withToken($token)->postJson("/api/v1/marketing/subscribers/{$subA['id']}/unsubscribe")
            ->assertOk()
            ->assertJsonPath('data.consented', false);

        $campaign = $this->withToken($token)->postJson('/api/v1/marketing/campaigns', [
            'list_id' => $list['id'],
            'name' => 'Q4 Release Brief',
            'channel' => 'email',
            'subject' => 'FunaOS Phase 10 Release',
            'body' => 'Highlights inside.',
        ])->assertStatus(201)->json('data');

        $this->assertSame(1, $campaign['recipients_count']);
        $this->assertSame('sent', $campaign['status']);
    }

    public function test_enterprise_assets_collaboration_and_partner_portal(): void
    {
        $token = $this->adminToken();

        $asset = $this->withToken($token)->postJson('/api/v1/assets', [
            'asset_tag' => 'SRV-001',
            'name' => 'Primary Rack Node',
            'category' => 'it_hardware',
            'location' => 'DC Rack A2',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->patchJson("/api/v1/assets/{$asset['id']}/status", [
            'condition_status' => 'maintenance',
        ])->assertOk()->assertJsonPath('data.condition_status', 'maintenance');

        $channels = $this->withToken($token)->getJson('/api/v1/collaboration/channels')->assertOk()->json('data');
        $this->assertNotEmpty($channels);

        $customChannel = $this->withToken($token)->postJson('/api/v1/collaboration/channels', [
            'name' => 'Finance Ops',
            'description' => 'Month-end close room',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/collaboration/channels/{$customChannel['id']}/messages", [
            'body' => 'Trial balance verified.',
        ])->assertStatus(201)->assertJsonPath('data.body', 'Trial balance verified.');

        $this->withToken($token)->postJson('/api/v1/collaboration/comments', [
            'entity_type' => 'enterprise_asset',
            'entity_id' => $asset['id'],
            'body' => 'Scheduled firmware upgrade.',
        ])->assertStatus(201);

        $this->withToken($token)
            ->getJson("/api/v1/collaboration/comments?entity_type=enterprise_asset&entity_id={$asset['id']}")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken($token)->getJson('/api/v1/portal/summary')
            ->assertOk()
            ->assertJsonStructure([
                'data' => ['partners', 'selected_contact_id', 'sales_orders', 'purchase_orders', 'invoices', 'tickets'],
            ]);
    }

    public function test_accounting_cash_flow_currency_rates_and_printable_documents(): void
    {
        $token = $this->adminToken();
        $admin = User::query()->where('email', 'admin@funaos.local')->firstOrFail();

        // Save FX rate USD -> MVR
        $this->withToken($token)->postJson('/api/v1/accounting/currency-rates', [
            'from_currency' => 'USD',
            'to_currency' => 'MVR',
            'rate' => '15.420000',
        ])->assertStatus(201);

        /** @var AccountingService $accounting */
        $accounting = app(AccountingService::class);
        $converted = $accounting->convertCurrency($admin->default_company_id, '100', 'USD', 'MVR');
        $this->assertSame(0, Decimal::comp($converted, '1542'));

        // Verify Cash Flow inside overview
        $overview = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $this->assertArrayHasKey('cash_flow', $overview['statements']);
        $this->assertArrayHasKey('cash_inflows', $overview['statements']['cash_flow']);
        $this->assertNotEmpty($overview['currency_rates']);

        // Create invoice & verify printable export + expanded search
        $contacts = $this->withToken($token)->getJson('/api/v1/contacts')->assertOk()->json('data');
        $inv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'lines' => [
                ['description' => 'Annual Enterprise License', 'quantity' => 1, 'unit_price' => 500, 'tax_rate_percent' => 10],
            ],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->getJson("/api/v1/invoicing/invoices/{$inv['id']}/print")
            ->assertOk()
            ->assertJsonPath('data.invoice_number', $inv['invoice_number']);

        // Payroll batch & printable payslips
        $this->withToken($token)->postJson('/api/v1/hr/employees', [
            'employee_code' => 'EMP-P10',
            'full_name' => 'Zayd Printable',
            'work_email' => 'zayd@funaos.local',
            'job_title' => 'Controller',
            'hire_date' => '2026-01-15',
            'base_salary' => 4000,
        ])->assertStatus(201);

        $run = $this->withToken($token)->postJson('/api/v1/payroll/runs', [
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->getJson("/api/v1/payroll/runs/{$run['id']}/print")
            ->assertOk()
            ->assertJsonPath('data.run_number', $run['run_number']);

        // Expanded universal search locates invoice and employee
        $invSearch = $this->withToken($token)->getJson('/api/v1/search?q=' . urlencode($inv['invoice_number']))->assertOk()->json('data');
        $this->assertTrue(collect($invSearch)->contains(fn ($r) => $r['type'] === 'invoice' && $r['id'] === $inv['id']));

        $empSearch = $this->withToken($token)->getJson('/api/v1/search?q=Zayd')->assertOk()->json('data');
        $this->assertTrue(collect($empSearch)->contains(fn ($r) => $r['type'] === 'employee'));
    }

    public function test_documents_binary_upload_download_and_sso_oidc_and_webauthn_challenge(): void
    {
        Storage::fake('local');
        $token = $this->adminToken();

        $file = UploadedFile::fake()->create('vendor-agreement.pdf', 64, 'application/pdf');
        $uploaded = $this->withToken($token)->post('/api/v1/documents/upload', [
            'title' => 'Vendor MSA PDF',
            'folder' => 'Legal',
            'file' => $file,
        ])->assertStatus(201)->json('data');

        $this->assertArrayNotHasKey('file_path', $uploaded);
        $this->assertSame('vendor-agreement.pdf', $uploaded['file_name']);

        $dl = $this->withToken($token)->get("/api/v1/documents/{$uploaded['id']}/download");
        $dl->assertOk();

        // WebAuthn challenge generation
        $this->withToken($token)->postJson('/api/v1/auth/passkeys/challenge')
            ->assertOk()
            ->assertJsonStructure(['data' => ['challenge_id', 'challenge', 'rp', 'user', 'allowCredentials']]);

        // OIDC SSO configure, redirect, and mocked callback
        $sso = $this->withToken($token)->postJson('/api/v1/iam/sso', [
            'protocol' => 'oidc',
            'name' => 'Corporate Okta OIDC',
            'client_id' => 'funaos-web-client',
            'client_secret' => 'secret-xyz',
            'discovery_url' => 'https://idp.example.test/.well-known/openid-configuration',
            'auto_provision_users' => true,
        ])->assertStatus(201)->json('data');

        Http::fake([
            'https://idp.example.test/.well-known/openid-configuration' => Http::response([
                'authorization_endpoint' => 'https://idp.example.test/oauth2/authorize',
                'token_endpoint' => 'https://idp.example.test/oauth2/token',
                'userinfo_endpoint' => 'https://idp.example.test/oauth2/userinfo',
            ], 200),
            'https://idp.example.test/oauth2/token' => Http::response([
                'access_token' => 'idp-access-123',
                'token_type' => 'Bearer',
            ], 200),
            'https://idp.example.test/oauth2/userinfo' => Http::response([
                'email' => 'sso.user@funaos.local',
                'name' => 'Federated SSO User',
            ], 200),
        ]);

        $redirect = $this->getJson("/api/v1/auth/sso/{$sso['id']}/redirect")
            ->assertOk()
            ->json('data');

        $this->assertStringContainsString('https://idp.example.test/oauth2/authorize', $redirect['authorize_url']);

        $callback = $this->postJson("/api/v1/auth/sso/{$sso['id']}/callback", [
            'code' => 'auth-code-999',
            'state' => $redirect['state'],
        ])->assertOk()->json('data');

        $this->assertNotEmpty($callback['token']);
        $this->assertSame('sso.user@funaos.local', $callback['user']['email']);
    }
}
