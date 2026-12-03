<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class Phase65BillingSchedulerPublicFeedAndDiagnosticsTest extends TestCase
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

    public function test_scheduled_billing_command_bills_due_subscriptions_and_sends_overdue_dunning(): void
    {
        $token = $this->adminToken();

        $customer = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'name' => 'Recurring Cloud Client',
            'email' => 'billing@cloudclient.test',
        ])->assertCreated()->json('data');

        $dueNextDate = now()->subDay()->toDateString();
        $expectedRolloverDate = now()->subDay()->addMonth()->toDateString();
        $futureNextDate = now()->addDays(15)->toDateString();

        $dueSub = $this->withToken($token)->postJson('/api/v1/sales/subscriptions', [
            'contact_id' => $customer['id'],
            'plan_name' => 'FunaOS Enterprise Plan',
            'billing_cycle' => 'monthly',
            'recurring_amount' => 450,
            'tax_rate_percent' => 10,
            'next_billing_date' => $dueNextDate,
        ])->assertCreated()->json('data');

        $futureSub = $this->withToken($token)->postJson('/api/v1/sales/subscriptions', [
            'contact_id' => $customer['id'],
            'plan_name' => 'Future Annual Addon',
            'billing_cycle' => 'annual',
            'recurring_amount' => 900,
            'next_billing_date' => $futureNextDate,
        ])->assertCreated()->json('data');

        // Also create and post an overdue AR invoice so scheduled dunning reminds it cleanly
        $overdueInv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $customer['id'],
            'issue_date' => now()->subDays(20)->toDateString(),
            'due_date' => now()->subDays(3)->toDateString(),
            'lines' => [
                ['description' => 'Advisory Retainer', 'quantity' => 1, 'unit_price' => 300],
            ],
        ])->assertCreated()->json('data');
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$overdueInv['id']}/post")->assertOk();

        $this->artisan('funaos:run-billing')
            ->expectsOutputToContain('1 billed, 1 reminded')
            ->assertExitCode(0);

        $subsAfter = $this->withToken($token)->getJson('/api/v1/sales/subscriptions')->assertOk()->json('data.subscriptions');
        $dueAfter = collect($subsAfter)->firstWhere('id', $dueSub['id']);
        $futureAfter = collect($subsAfter)->firstWhere('id', $futureSub['id']);

        $this->assertSame(1, $dueAfter['cycles_billed']);
        $this->assertNotNull($dueAfter['last_billed_at']);
        $this->assertSame($expectedRolloverDate, substr((string) $dueAfter['next_billing_date'], 0, 10));
        $this->assertSame(0, $futureAfter['cycles_billed']);

        $notificationsRes = $this->withToken($token)->getJson('/api/v1/notifications')->assertOk()->json('data');
        $notifications = $notificationsRes['items'] ?? $notificationsRes;
        $this->assertTrue(collect($notifications)->contains(fn (array $n) => str_contains($n['title'] ?? '', $overdueInv['invoice_number'])));

        $events = collect(Schedule::events())->map(fn ($event) => $event->command ?? '');
        $this->assertTrue($events->contains(fn (string $cmd) => str_contains($cmd, 'funaos:run-billing')));
    }

    public function test_public_website_directory_and_blog_endpoints_only_serve_published_content(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => 'Draft Hidden Page',
            'sections' => [['id' => 'h', 'type' => 'hero', 'heading' => 'Draft']],
        ])->assertCreated();

        $pubPage = $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => 'Customer Hub',
            'sections' => [['id' => 'h', 'type' => 'hero', 'heading' => 'Welcome Hub']],
        ])->assertCreated()->json('data');
        $this->withToken($token)->postJson("/api/v1/website/pages/{$pubPage['id']}/publish")->assertOk();

        $pubPost = $this->withToken($token)->postJson('/api/v1/website/posts', [
            'title' => 'Q4 Platform Release',
            'excerpt' => 'Highlights from FunaOS.',
            'body' => 'Automated billing, public portal, and diagnostics.',
            'publish' => true,
        ])->assertCreated()->json('data');

        $draftPost = $this->withToken($token)->postJson('/api/v1/website/posts', [
            'title' => 'Internal Draft Post',
            'body' => 'Should stay hidden.',
            'publish' => false,
        ])->assertCreated()->json('data');

        $feed = $this->getJson('/api/v1/website/public')->assertOk()->json('data');
        $this->assertTrue(collect($feed['pages'])->contains('slug', 'customer-hub'));
        $this->assertFalse(collect($feed['pages'])->contains('slug', 'draft-hidden-page'));
        $this->assertTrue(collect($feed['posts'])->contains('slug', $pubPost['slug']));
        $this->assertFalse(collect($feed['posts'])->contains('slug', $draftPost['slug']));

        $this->getJson("/api/v1/website/public/posts/{$pubPost['slug']}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Q4 Platform Release');
        $this->getJson("/api/v1/website/public/posts/{$draftPost['slug']}")
            ->assertStatus(404);
    }

    public function test_system_health_telemetry_returns_runtime_checks(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)
            ->getJson('/api/v1/system/health')
            ->assertOk()
            ->assertJsonPath('data.overall', 'healthy')
            ->assertJsonStructure([
                'data' => [
                    'overall',
                    'php_version',
                    'laravel_version',
                    'environment',
                    'checks' => ['database', 'cache', 'queue', 'storage', 'search', 'observability'],
                    'checked_at',
                ],
            ]);
    }
}
