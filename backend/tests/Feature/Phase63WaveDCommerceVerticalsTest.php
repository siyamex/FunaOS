<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase63WaveDCommerceVerticalsTest extends TestCase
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

    public function test_pos_split_loyalty_refund_ecommerce_cart_and_portal_quote_accept(): void
    {
        $token = $this->adminToken();
        $whId = $this->withToken($token)->getJson('/api/v1/inventory/overview')
            ->assertOk()
            ->json('data.warehouses.0.id');

        $productId = $this->withToken($token)->postJson('/api/v1/products', [
            'sku' => 'POS-ITEM-1',
            'name' => 'POS Gadget',
            'product_type' => 'storable',
            'sale_price' => 100,
            'cost_price' => 50,
            'tax_rate_percent' => 0,
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson('/api/v1/inventory/adjust', [
            'product_id' => $productId,
            'warehouse_id' => $whId,
            'quantity_delta' => 10,
            'reason' => 'Opening stock',
        ])->assertCreated();

        $customerId = $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'individual',
            'is_customer' => true,
            'name' => 'VIP Shopper',
            'email' => 'vip@funa.test',
        ])->assertCreated()->json('data.id');

        // 1. POS split checkout + loyalty points + refund
        $shiftId = $this->withToken($token)->postJson('/api/v1/pos/shifts/open', [
            'terminal_code' => 'POS-99',
            'opening_cash' => 100,
        ])->assertCreated()->json('data.id');

        $posOrder = $this->withToken($token)->postJson('/api/v1/pos/checkout', [
            'pos_shift_id' => $shiftId,
            'client_tx_id' => 'split-tx-1',
            'payment_method' => 'split',
            'cash_amount' => 40,
            'card_amount' => 60,
            'contact_id' => $customerId,
            'lines' => [['product_id' => $productId, 'quantity' => 1]],
        ])->assertCreated()->json('data.order');

        $this->assertSame('split', $posOrder['payment_method']);
        $this->assertDatabaseHas('contacts', ['id' => $customerId, 'loyalty_points' => 10]);

        $this->withToken($token)->postJson("/api/v1/pos/orders/{$posOrder['id']}/refund")
            ->assertOk()
            ->assertJsonPath('data.status', 'refunded');

        // 2. eCommerce saved cart + fixed coupon + shipping tracking
        $this->withToken($token)->postJson('/api/v1/ecommerce/cart', [
            'session_key' => 'sess-abc',
            'customer_email' => 'vip@funa.test',
            'items' => [['product_id' => $productId, 'quantity' => 2]],
        ])->assertOk()->assertJsonPath('data.session_key', 'sess-abc');

        $this->withToken($token)->postJson('/api/v1/ecommerce/coupons', [
            'code' => 'FLAT25',
            'discount_type' => 'fixed',
            'discount_amount' => 25,
            'max_uses' => 5,
        ])->assertCreated();

        $ecomId = $this->withToken($token)->postJson('/api/v1/ecommerce/checkout', [
            'customer_name' => 'VIP Shopper',
            'customer_email' => 'vip@funa.test',
            'coupon_code' => 'FLAT25',
            'shipping_address' => '42 Harbor Way',
            'items' => [['product_id' => $productId, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->patchJson("/api/v1/ecommerce/orders/{$ecomId}/status", [
            'status' => 'shipped',
            'shipping_carrier' => 'DHL',
            'tracking_number' => 'DHL-9901',
        ])->assertOk()->assertJsonPath('data.tracking_number', 'DHL-9901');

        // 3. Partner Portal order acceptance + Website public endpoint
        $quoteId = $this->withToken($token)->postJson('/api/v1/sales/orders', [
            'contact_id' => $customerId,
            'warehouse_id' => $whId,
            'lines' => [['product_id' => $productId, 'quantity' => 1]],
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/portal/orders/{$quoteId}/accept", [
            'accepted_by' => 'VIP Shopper',
        ])->assertOk()->assertJsonPath('data.status', 'confirmed');

        $pageId = $this->withToken($token)->postJson('/api/v1/website/pages', [
            'title' => 'Fall Catalog',
            'sections' => [['id' => 's1', 'type' => 'hero', 'heading' => 'New Arrivals']],
        ])->assertCreated()->json('data.id');
        $this->withToken($token)->postJson("/api/v1/website/pages/{$pageId}/publish")->assertOk();

        $this->getJson('/api/v1/website/public/fall-catalog')
            ->assertOk()
            ->assertJsonPath('data.title', 'Fall Catalog');
    }

    public function test_crm_schedule_marketing_segment_and_vertical_billing_gl_bridges(): void
    {
        $token = $this->adminToken();

        // 1. CRM scheduled activity & Marketing segment import + scheduled campaign
        $leadId = $this->withToken($token)->postJson('/api/v1/crm/leads', [
            'title' => 'Hospital EMR Rollout',
            'expected_revenue' => 25000,
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/crm/leads/{$leadId}/activities", [
            'activity_type' => 'meeting',
            'summary' => 'Architecture demo',
            'scheduled_at' => now()->addDays(2)->toIso8601String(),
        ])->assertCreated();

        $this->withToken($token)->postJson('/api/v1/contacts', [
            'type' => 'company',
            'is_customer' => true,
            'name' => 'Clinic Partner',
            'email' => 'clinic@partner.test',
        ])->assertCreated();

        $listId = $this->withToken($token)->postJson('/api/v1/marketing/lists', [
            'name' => 'Hospital Prospects',
        ])->assertCreated()->json('data.id');

        $impRes = $this->withToken($token)->postJson("/api/v1/marketing/lists/{$listId}/import-contacts", ['segment' => 'customers'])
            ->assertOk();
        $this->assertGreaterThanOrEqual(1, (int) $impRes->json('data.imported_count'));

        $this->withToken($token)->postJson('/api/v1/marketing/campaigns', [
            'list_id' => $listId,
            'name' => 'Spring Promo',
            'channel' => 'email',
            'utm_source' => 'crm',
            'utm_campaign' => 'spring26',
            'scheduled_at' => now()->addDays(3)->toIso8601String(),
            'subject' => 'Save 15%',
            'body' => 'Book a demo',
        ])->assertCreated()->assertJsonPath('data.status', 'scheduled');

        // 2. Healthcare vitals + billing to invoice
        $patientId = $this->withToken($token)->postJson('/api/v1/healthcare/patients', [
            'mrn' => 'MRN-WD-01',
            'full_name' => 'Amina Care',
        ])->assertCreated()->json('data.id');

        $encId = $this->withToken($token)->postJson('/api/v1/healthcare/encounters', [
            'patient_id' => $patientId,
            'clinician_name' => 'Dr. Sami',
            'encounter_type' => 'outpatient',
            'chief_complaint' => 'Annual Physical',
            'vitals' => ['bp' => '118/76', 'temp_c' => 36.7, 'pulse' => 72],
            'soap_notes' => ['subjective' => 'Feels well', 'assessment' => 'Healthy'],
            'prescriptions' => [['drug' => 'Vitamin D3', 'dosage' => '1000 IU daily']],
        ])->assertCreated()->json('data.id');

        $billRes = $this->withToken($token)->postJson("/api/v1/healthcare/encounters/{$encId}/bill", ['fee' => 120])
            ->assertCreated();
        $this->assertEquals(120, (float) $billRes->json('data.invoice.grand_total'));

        // 3. Education tuition invoice bridge
        $courseId = $this->withToken($token)->postJson('/api/v1/education/courses', [
            'course_code' => 'FIN-401',
            'title' => 'Corporate Finance',
            'term_code' => '2026-FALL',
            'credits' => 3,
            'tuition_fee' => 850,
            'instructor_name' => 'Prof. Tariq',
        ])->assertCreated()->json('data.id');

        $enrId = $this->withToken($token)->postJson("/api/v1/education/courses/{$courseId}/enrollments", [
            'student_id_code' => 'STU-901',
            'student_name' => 'Lina Farid',
        ])->assertCreated()->json('data.id');

        $tuitionRes = $this->withToken($token)->postJson("/api/v1/education/enrollments/{$enrId}/invoice")
            ->assertCreated();
        $this->assertEquals(850, (float) $tuitionRes->json('data.invoice.grand_total'));

        // 4. Grants budget line cap & GL posting
        $grantId = $this->withToken($token)->postJson('/api/v1/grants/programs', [
            'grant_code' => 'GRT-WD-1',
            'title' => 'Solar Microgrids',
            'donor_name' => 'Green Earth Trust',
            'total_awarded' => 10000,
            'start_date' => now()->toDateString(),
            'restricted' => true,
        ])->assertCreated()->json('data.id');

        $lineId = $this->withToken($token)->postJson("/api/v1/grants/programs/{$grantId}/budget-lines", [
            'category' => 'Equipment',
            'allocated_amount' => 3000,
        ])->assertCreated()->json('data.id');

        $this->withToken($token)->postJson("/api/v1/grants/programs/{$grantId}/disbursements", [
            'purpose' => 'Oversized Purchase',
            'beneficiary_name' => 'Vendor X',
            'amount' => 3500,
            'budget_line_id' => $lineId,
        ])->assertStatus(422)->assertJsonPath('error.code', 'BUDGET_LINE_EXCEEDED');

        $disb = $this->withToken($token)->postJson("/api/v1/grants/programs/{$grantId}/disbursements", [
            'purpose' => 'Battery Bank',
            'beneficiary_name' => 'SolarCo',
            'amount' => 2500,
            'budget_line_id' => $lineId,
            'post_to_gl' => true,
        ])->assertCreated()->json('data');

        $this->assertNotEmpty($disb['journal_entry_id']);
    }
}
