<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->foreignUuid('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('subscription_number', 40);
            $table->string('plan_name');
            $table->string('billing_cycle', 24)->default('monthly');
            $table->decimal('recurring_amount', 18, 6);
            $table->decimal('tax_rate_percent', 5, 2)->default(0);
            $table->string('currency_code', 3);
            $table->string('status', 24)->default('active');
            $table->date('next_billing_date');
            $table->timestamp('last_billed_at')->nullable();
            $table->unsignedInteger('cycles_billed')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'subscription_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_subscriptions');
    }
};
