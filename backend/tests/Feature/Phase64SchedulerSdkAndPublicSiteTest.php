<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class Phase64SchedulerSdkAndPublicSiteTest extends TestCase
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

    public function test_scheduled_recurring_journals_command_posts_due_templates_and_skips_future_ones(): void
    {
        $token = $this->adminToken();
        $acc = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $genJournal = collect($acc['journals'])->firstWhere('code', 'GEN');
        $expAcc = collect($acc['accounts'])->firstWhere('code', '6000');
        $bankAcc = collect($acc['accounts'])->firstWhere('code', '1010');

        $dueDate = now()->subDay()->toDateString();
        $expectedNextDate = now()->subDay()->addMonth()->toDateString();
        $futureDate = now()->addDays(10)->toDateString();

        $dueTemplate = $this->withToken($token)->postJson('/api/v1/accounting/recurring', [
            'journal_id' => $genJournal['id'],
            'name' => 'Scheduled Depreciation Run',
            'frequency' => 'monthly',
            'next_run_date' => $dueDate,
            'lines' => [
                ['account_id' => $expAcc['id'], 'description' => 'Monthly dep', 'debit' => 900, 'credit' => 0],
                ['account_id' => $bankAcc['id'], 'description' => 'Acc dep credit', 'debit' => 0, 'credit' => 900],
            ],
        ])->assertCreated()->json('data');

        $futureTemplate = $this->withToken($token)->postJson('/api/v1/accounting/recurring', [
            'journal_id' => $genJournal['id'],
            'name' => 'Future Quarterly Accrual',
            'frequency' => 'quarterly',
            'next_run_date' => $futureDate,
            'lines' => [
                ['account_id' => $expAcc['id'], 'description' => 'Future exp', 'debit' => 450, 'credit' => 0],
                ['account_id' => $bankAcc['id'], 'description' => 'Future bank', 'debit' => 0, 'credit' => 450],
            ],
        ])->assertCreated()->json('data');

        $this->artisan('funaos:run-recurring')
            ->expectsOutputToContain('1 posted')
            ->assertExitCode(0);

        $after = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $dueAfter = collect($after['recurring_journals'])->firstWhere('id', $dueTemplate['id']);
        $futureAfter = collect($after['recurring_journals'])->firstWhere('id', $futureTemplate['id']);

        $this->assertNotNull($dueAfter['last_run_at']);
        $this->assertSame($expectedNextDate, substr((string) $dueAfter['next_run_date'], 0, 10));
        $this->assertNull($futureAfter['last_run_at']);
        $this->assertSame($futureDate, substr((string) $futureAfter['next_run_date'], 0, 10));

        $postedEntry = collect($after['entries'])->firstWhere('reference', 'REC-Scheduled Depreciation Run');
        $this->assertNotNull($postedEntry);
        $this->assertSame('posted', $postedEntry['status']);

        $events = collect(Schedule::events())->map(fn ($event) => $event->command ?? '');
        $this->assertTrue($events->contains(fn (string $cmd) => str_contains($cmd, 'funaos:run-recurring')));
    }

    public function test_public_website_endpoint_serves_published_pages_and_hides_drafts(): void
    {
        $token = $this->adminToken();

        $draft = $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => 'Autumn Release Notes',
            'seo_title' => 'Autumn 2026 ERP Release',
            'seo_description' => 'All enterprise improvements.',
            'sections' => [
                ['id' => 'hero', 'type' => 'hero', 'heading' => 'Wave A-D Live', 'body' => 'Complete platform release.'],
            ],
        ])->assertCreated()->json('data');

        // Draft must stay hidden from unauthenticated public visitors
        $this->getJson("/api/v1/website/public/{$draft['slug']}")->assertStatus(404);

        $this->withToken($token)->postJson("/api/v1/website/pages/{$draft['id']}/publish")->assertOk();

        $this->getJson("/api/v1/website/public/{$draft['slug']}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Autumn Release Notes')
            ->assertJsonPath('data.seo_title', 'Autumn 2026 ERP Release')
            ->assertJsonPath('data.status', 'published');
    }
}
