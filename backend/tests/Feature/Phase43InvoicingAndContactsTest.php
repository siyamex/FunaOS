<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase43InvoicingAndContactsTest extends TestCase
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

    public function test_invoicing_draft_cancel_guards_posted_and_exports_filtered_csv(): void
    {
        $token = $this->adminToken();

        $customer = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'name' => '=SUM(A1) Client Corp',
            'email' => 'client43@example.test',
        ])->assertStatus(201)->json('data');

        $postedInv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $customer['id'],
            'lines' => [['description' => 'Posted Retainer', 'quantity' => 1, 'unit_price' => 500, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$postedInv['id']}/post")
            ->assertOk()
            ->assertJsonPath('data.status', 'posted');

        // Posted invoice cannot be cancelled directly
        $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$postedInv['id']}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'INVALID_INVOICE_STATE');

        $draftInv = $this->withToken($token)->postJson('/api/v1/invoicing/invoices', [
            'invoice_type' => 'customer_invoice',
            'contact_id' => $customer['id'],
            'lines' => [['description' => 'Draft Advisory', 'quantity' => 1, 'unit_price' => 300, 'tax_rate_percent' => 0]],
        ])->assertStatus(201)->json('data');

        $cancelled = $this->withToken($token)->postJson("/api/v1/invoicing/invoices/{$draftInv['id']}/cancel")
            ->assertOk()
            ->json('data');
        $this->assertSame('cancelled', $cancelled['status']);

        // Filtered index lists cancelled draft only
        $filtered = $this->withToken($token)->getJson('/api/v1/invoicing/invoices?status=cancelled')
            ->assertOk()->json('data');
        $nums = collect($filtered)->pluck('invoice_number')->all();
        $this->assertContains($draftInv['invoice_number'], $nums);
        $this->assertNotContains($postedInv['invoice_number'], $nums);

        // Filtered CSV export neutralizes partner formula & includes only cancelled
        $res = $this->withToken($token)->get('/api/v1/invoicing/invoices/export?status=cancelled');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Invoice #', $csv);
        $this->assertStringContainsString($draftInv['invoice_number'], $csv);
        $this->assertStringNotContainsString($postedInv['invoice_number'], $csv);
        $this->assertStringContainsString("'=SUM(A1) Client Corp", $csv);

        $cancelAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=invoicing.invoice.cancelled')
            ->assertOk()->json('data');
        $this->assertNotEmpty($cancelAudit['items'] ?? $cancelAudit);

        $exportAudit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=invoicing.invoices.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($exportAudit['items'] ?? $exportAudit);
    }

    public function test_contacts_role_filter_and_directory_csv_export(): void
    {
        $token = $this->adminToken();

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'is_supplier' => false,
            'name' => '=HYPERLINK("http://bad") BuyerCo',
            'email' => 'buyer43@example.test',
        ])->assertStatus(201);

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => false,
            'is_supplier' => true,
            'name' => 'Vendor43 Supplies',
            'email' => 'vendor43@example.test',
        ])->assertStatus(201);

        $res = $this->withToken($token)->get('/api/v1/contacts/export?role=customer');
        $res->assertOk();
        $this->assertStringContainsString('text/csv', (string) $res->headers->get('content-type'));

        $csv = $res->streamedContent();
        $this->assertStringContainsString('Payment Terms Days', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Vendor43 Supplies', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=contacts.exported')
            ->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}
