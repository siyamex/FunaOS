<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase28ExpenseRejectAndDocumentsAuditTest extends TestCase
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

    public function test_expense_claim_rejection_updates_status_blocks_duplicate_and_audits(): void
    {
        $token = $this->adminToken();

        $claim = $this->withToken($token)->postJson('/api/v1/expenses/claims', [
            'category' => 'travel',
            'description' => 'Duplicate Taxi Receipt',
            'amount' => 95,
        ])->assertStatus(201)->json('data');

        $rejected = $this->withToken($token)->postJson("/api/v1/expenses/claims/{$claim['id']}/reject", [
            'reason' => 'Receipt already reimbursed on EXP-0001',
        ])->assertOk()->json('data');

        $this->assertSame('rejected', $rejected['status']);

        // Subsequent approve or reject on rejected claim must fail with INVALID_EXPENSE_STATE
        $this->withToken($token)->postJson("/api/v1/expenses/claims/{$claim['id']}/approve")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_EXPENSE_STATE');

        $logs = $this->withToken($token)->getJson('/api/v1/audit-logs')->assertOk()->json('data');
        $this->assertNotNull(collect($logs)->firstWhere('event', 'expenses.claim.rejected'));
    }

    public function test_documents_filtering_search_and_status_updates_emit_audit_logs(): void
    {
        $token = $this->adminToken();

        $sop = $this->withToken($token)->postJson('/api/v1/documents', [
            'folder' => 'Security Policies',
            'title' => 'Zero-Trust Access Policy',
            'doc_type' => 'policy',
            'content' => 'All API calls require company isolation.',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/documents', [
            'folder' => 'HR Onboarding',
            'title' => 'Welcome Handbook',
            'doc_type' => 'wiki',
            'content' => 'First week checklist.',
        ])->assertStatus(201);

        $this->withToken($token)->patchJson("/api/v1/documents/{$sop['id']}", [
            'status' => 'approved',
        ])->assertOk()->assertJsonPath('data.version', 2);

        // Filter by status=approved & q=Zero-Trust
        $filtered = $this->withToken($token)->getJson('/api/v1/documents?status=approved&q=Zero-Trust')
            ->assertOk()
            ->json('data');

        $this->assertCount(1, $filtered);
        $this->assertSame($sop['id'], $filtered[0]['id']);

        $logs = $this->withToken($token)->getJson('/api/v1/audit-logs')->assertOk()->json('data');
        $this->assertNotNull(collect($logs)->firstWhere('event', 'documents.created'));
        $this->assertNotNull(collect($logs)->firstWhere('event', 'documents.updated'));
    }
}
