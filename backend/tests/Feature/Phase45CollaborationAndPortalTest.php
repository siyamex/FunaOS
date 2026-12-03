<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase45CollaborationAndPortalTest extends TestCase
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

    public function test_collaboration_channel_transcript_csv_export_and_audit(): void
    {
        $token = $this->adminToken();

        $channel = $this->withToken($token)->postJson('/api/v1/collaboration/channels', [
            'name' => 'ops-war-room',
            'description' => 'Critical dispatch coordination',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/collaboration/channels/{$channel['id']}/messages", [
            'body' => '=SUM(A1) Confirming shipment #904 cleared customs',
        ])->assertStatus(201);

        $res = $this->withToken($token)->get("/api/v1/collaboration/channels/{$channel['id']}/export");
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Author Email', $csv);
        $this->assertStringContainsString('#ops-war-room', $csv);
        $this->assertStringContainsString("'=SUM(A1) Confirming shipment #904 cleared customs", $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=collaboration.channel.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_partner_portal_statement_csv_export_and_audit(): void
    {
        $token = $this->adminToken();

        $partner = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'name' => '=HYPERLINK("bad") Pacific Cargo',
            'email' => 'pacific45@example.test',
        ])->assertStatus(201)->json('data');

        $inv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $partner['id'],
            'lines' => [['description' => 'Freight Forwarding', 'quantity' => 1, 'unit_price' => 840, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$inv['id']}/post")->assertOk();

        $tkt = $this->withToken($token)->postJson('/api/v1/portal/tickets', [
            'contact_id' => $partner['id'],
            'subject' => 'Customs manifest copy request',
            'description' => 'Need signed copy of bill of lading',
            'priority' => 'high',
        ])->assertStatus(201)->json('data');

        $res = $this->withToken($token)->get("/api/v1/portal/export?contact_id={$partner['id']}");
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Reference #', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString($inv['invoice_number'], $csv);
        $this->assertStringContainsString($tkt['ticket_number'], $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=portal.statement.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}
