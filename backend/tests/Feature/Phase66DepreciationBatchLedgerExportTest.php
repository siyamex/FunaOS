<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schedule;
use Tests\TestCase;

class Phase66DepreciationBatchLedgerExportTest extends TestCase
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

    public function test_disposed_asset_guard_and_idempotent_monthly_batch_depreciation_scheduler(): void
    {
        $token = $this->adminToken();

        $activeAsset = $this->withToken($token)->postJson('/api/v1/accounting/assets', [
            'asset_code' => 'FA-P66-01',
            'name' => 'Server Rack Cluster',
            'acquisition_date' => '2026-01-01',
            'acquisition_cost' => 12000,
            'salvage_value' => 0,
            'useful_life_months' => 60,
        ])->assertCreated()->json('data');

        $disposedAsset = $this->withToken($token)->postJson('/api/v1/accounting/assets', [
            'asset_code' => 'FA-P66-02',
            'name' => 'Retired Forklift',
            'acquisition_date' => '2025-01-01',
            'acquisition_cost' => 6000,
            'salvage_value' => 0,
            'useful_life_months' => 60,
        ])->assertCreated()->json('data');

        $this->withToken($token)->postJson("/api/v1/accounting/assets/{$disposedAsset['id']}/dispose", [
            'disposal_amount' => 1500,
        ])->assertOk();

        // Guard: disposed asset cannot be individually depreciated
        $this->withToken($token)
            ->postJson("/api/v1/accounting/assets/{$disposedAsset['id']}/depreciate")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'ASSET_DISPOSED');

        // Batch endpoint depreciates only active asset
        $batch = $this->withToken($token)
            ->postJson('/api/v1/accounting/assets/depreciate-all', ['entry_date' => '2026-12-01'])
            ->assertOk()
            ->json('data');

        $this->assertSame(1, $batch['depreciated_count']);
        $this->assertSame(0, $batch['skipped_count']);

        // Second sweep in same month idempotently skips the already-depreciated active asset
        $this->artisan('funaos:run-depreciation', ['--date' => '2026-12-15'])
            ->expectsOutputToContain('0 posted, 1 skipped')
            ->assertExitCode(0);

        $overview = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $after = collect($overview['fixed_assets'])->firstWhere('id', $activeAsset['id']);
        $this->assertEquals(200.0, (float) $after['accumulated_depreciation']);

        $events = collect(Schedule::events())->map(fn ($event) => $event->command ?? '');
        $this->assertTrue($events->contains(fn (string $cmd) => str_contains($cmd, 'funaos:run-depreciation')));
    }

    public function test_general_ledger_csv_export_sanitizes_formulas_and_records_audit_log(): void
    {
        $token = $this->adminToken();
        $acc = $this->withToken($token)->getJson('/api/v1/accounting/overview')->assertOk()->json('data');
        $genJournal = collect($acc['journals'])->firstWhere('code', 'GEN') ?? $acc['journals'][0];
        $cashAcc = collect($acc['accounts'])->firstWhere('code', '1010') ?? $acc['accounts'][0];
        $revAcc = collect($acc['accounts'])->firstWhere('code', '4000') ?? $acc['accounts'][1];

        $this->withToken($token)->postJson('/api/v1/accounting/entries', [
            'journal_id' => $genJournal['id'],
            'entry_date' => now()->toDateString(),
            'reference' => '=CMD|calc',
            'lines' => [
                ['account_id' => $cashAcc['id'], 'description' => '=SUM(A1:A2)', 'debit' => 500, 'credit' => 0],
                ['account_id' => $revAcc['id'], 'description' => 'Consulting income', 'debit' => 0, 'credit' => 500],
            ],
        ])->assertCreated();

        $res = $this->withToken($token)->get('/api/v1/accounting/entries/export');
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString("'=CMD|calc", $csv);
        $this->assertStringContainsString("'=SUM(A1:A2)", $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=accounting.general_ledger.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}
