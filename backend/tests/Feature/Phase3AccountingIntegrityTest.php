<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Modules\Accounting\Models\Account;
use App\Modules\Accounting\Models\FiscalPeriod;
use App\Modules\Accounting\Models\Journal;
use App\Modules\Accounting\Models\JournalEntry;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase3AccountingIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_unbalanced_entries_rejected_posted_entries_immutable_and_period_locks_enforced(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $bank = Account::query()->withoutGlobalScopes()->where('code', '1010')->firstOrFail();
        $equity = Account::query()->withoutGlobalScopes()->where('code', '3000')->firstOrFail();
        $journal = Journal::query()->withoutGlobalScopes()->where('code', 'GEN')->firstOrFail();

        // 1. Unbalanced entry must be rejected
        $this->withToken($token)->postJson('/api/v1/accounting/entries', [
            'journal_id' => $journal->id,
            'entry_date' => now()->toDateString(),
            'reference' => 'BAD-JE',
            'post_immediately' => true,
            'lines' => [
                ['account_id' => $bank->id, 'description' => 'Capital Injection', 'debit' => 1000, 'credit' => 0],
                ['account_id' => $equity->id, 'description' => 'Owner Equity', 'debit' => 0, 'credit' => 900],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'UNBALANCED_JOURNAL_ENTRY');

        // 2. Balanced entry succeeds
        $je = $this->withToken($token)->postJson('/api/v1/accounting/entries', [
            'journal_id' => $journal->id,
            'entry_date' => now()->toDateString(),
            'reference' => 'CAP-001',
            'post_immediately' => true,
            'lines' => [
                ['account_id' => $bank->id, 'description' => 'Capital Injection', 'debit' => 5000, 'credit' => 0],
                ['account_id' => $equity->id, 'description' => 'Owner Equity', 'debit' => 0, 'credit' => 5000],
            ],
        ])->assertStatus(201)->json('data');

        // 3. Posted entry cannot be silently modified or deleted
        $model = JournalEntry::query()->withoutGlobalScopes()->findOrFail($je['id']);
        $caught = false;
        try {
            $model->update(['reference' => 'HACKED']);
        } catch (DomainException $e) {
            $caught = $e->errorCode === 'JOURNAL_ENTRY_IMMUTABLE';
        }
        $this->assertTrue($caught);

        // 4. Reversal creates mirror entry and marks original reversed
        $reversal = $this->withToken($token)->postJson("/api/v1/accounting/entries/{$je['id']}/reverse", [
            'reversal_date' => now()->toDateString(),
        ])->assertStatus(201)->json('data');

        $this->assertSame($je['id'], $reversal['reversed_entry_id']);
        $this->assertSame('reversed', $model->fresh()->status);

        // 5. Fixed asset monthly depreciation posts balanced entry
        $asset = $this->withToken($token)->postJson('/api/v1/accounting/assets', [
            'asset_code' => 'SRV-01',
            'name' => 'Rack Server',
            'acquisition_date' => now()->toDateString(),
            'acquisition_cost' => 3600,
            'salvage_value' => 0,
            'useful_life_months' => 36,
        ])->assertStatus(201)->json('data');

        $dep = $this->withToken($token)->postJson("/api/v1/accounting/assets/{$asset['id']}/depreciate")
            ->assertOk()->json('data');
        $this->assertSame(0, Decimal::comp($dep['asset']['accumulated_depreciation'], '100'));

        // 6. Close fiscal period and verify backdated/current-period posting is blocked
        $period = FiscalPeriod::query()->withoutGlobalScopes()->firstOrFail();
        $this->withToken($token)->postJson("/api/v1/accounting/periods/{$period->id}/close")
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');

        $this->withToken($token)->postJson('/api/v1/accounting/entries', [
            'journal_id' => $journal->id,
            'entry_date' => now()->toDateString(),
            'reference' => 'LOCKED-TEST',
            'post_immediately' => true,
            'lines' => [
                ['account_id' => $bank->id, 'description' => 'Test', 'debit' => 100, 'credit' => 0],
                ['account_id' => $equity->id, 'description' => 'Test', 'debit' => 0, 'credit' => 100],
            ],
        ])->assertStatus(422)
            ->assertJsonPath('error.code', 'FISCAL_PERIOD_LOCKED');
    }
}
