<?php

namespace Tests\Feature;

use App\Core\IAM\Models\Role;
use App\Core\IAM\Models\UserRoleAssignment;
use App\Core\Shared\Decimal;
use App\Core\Tenancy\Models\Company;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase17DashboardKpiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_dashboard_returns_live_permission_gated_business_kpis(): void
    {
        $adminToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');

        $contacts = $this->withToken($adminToken)->getJson('/api/v1/contacts')->assertOk()->json('data');

        // Create & post an invoice ($550 total with 10% tax) and an active monthly subscription ($250)
        $inv = $this->withToken($adminToken)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $contacts[0]['id'],
            'lines' => [['description' => 'Audit Retainer', 'quantity' => 1, 'unit_price' => 500, 'tax_rate_percent' => 10]],
        ])->assertStatus(201)->json('data');

        $this->withToken($adminToken)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();

        $this->withToken($adminToken)->postJson('/api/v1/sales/subscriptions', [
            'contact_id' => $contacts[0]['id'],
            'plan_name' => 'Dashboard MRR Plan',
            'billing_cycle' => 'monthly',
            'recurring_amount' => 250,
        ])->assertStatus(201);

        $dash = $this->withToken($adminToken)->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $kpis = $dash['business_kpis'];

        $this->assertSame(0, Decimal::comp((string) $kpis['receivables_due'], '550'));
        $this->assertSame(0, Decimal::comp((string) $kpis['mrr'], '250'));
        $this->assertSame(1, $kpis['active_subscriptions']);

        // Limited user with ONLY workspace-viewer role must NOT see financial/sales/CRM KPIs
        $tenant = Tenant::query()->firstOrFail();
        $company = Company::query()->where('tenant_id', $tenant->id)->firstOrFail();
        $viewerRole = Role::query()->where('tenant_id', $tenant->id)->where('slug', 'workspace-viewer')->firstOrFail();

        $viewer = User::query()->create([
            'tenant_id' => $tenant->id,
            'default_company_id' => $company->id,
            'name' => 'Viewer Only',
            'email' => 'viewer@funaos.local',
            'password' => Hash::make('Viewer@123456'),
            'status' => 'active',
        ]);
        $viewer->companies()->attach($company->id, ['is_default' => true, 'joined_at' => now()]);
        UserRoleAssignment::query()->create(['user_id' => $viewer->id, 'role_id' => $viewerRole->id, 'company_id' => $company->id]);

        $viewerToken = $this->postJson('/api/v1/auth/login', [
            'email' => 'viewer@funaos.local',
            'password' => 'Viewer@123456',
        ])->assertOk()->json('data.token');

        $viewerDash = $this->withToken($viewerToken)->getJson('/api/v1/dashboard')->assertOk()->json('data');
        $this->assertEmpty($viewerDash['business_kpis']);
    }
}
