<?php

namespace Tests\Feature;

use App\Core\Audit\Models\AuditLog;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class AuditIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    public function test_audit_logs_are_immutable_and_hash_chain_detects_tampering(): void
    {
        $token = $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->json('data.token');

        $verifyOk = $this->withToken($token)
            ->getJson('/api/v1/audit-logs/verify')
            ->assertOk();

        $this->assertTrue($verifyOk->json('data.valid'));
        $this->assertGreaterThanOrEqual(2, $verifyOk->json('data.checked_count'));

        // Eloquent model prevents mutation
        $first = AuditLog::query()->firstOrFail();
        $caught = false;
        try {
            $first->update(['event' => 'tampered']);
        } catch (LogicException) {
            $caught = true;
        }
        $this->assertTrue($caught, 'AuditLog model must reject updates.');

        // Simulate raw SQL tampering & verify chain detects it
        DB::table('audit_logs')->where('id', $first->id)->update(['event' => 'tampered.raw.sql']);

        $verifyFailed = $this->withToken($token)
            ->getJson('/api/v1/audit-logs/verify')
            ->assertOk();

        $this->assertFalse($verifyFailed->json('data.valid'));
        $this->assertSame($first->id, $verifyFailed->json('data.broken_at_id'));
    }
}
