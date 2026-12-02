<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Shared Master Data: Contacts (Customers, Suppliers, Individuals)
        Schema::create('contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('parent_contact_id')->nullable();
            $table->string('type', 32)->default('company'); // company | individual
            $table->boolean('is_customer')->default(true);
            $table->boolean('is_supplier')->default(false);
            $table->string('name');
            $table->string('email')->nullable()->index();
            $table->string('phone', 64)->nullable();
            $table->string('tax_id', 64)->nullable();
            $table->string('address_line1')->nullable();
            $table->string('city', 120)->nullable();
            $table->char('country_code', 2)->nullable();
            $table->char('currency_code', 3)->default('USD');
            $table->unsignedInteger('payment_terms_days')->default(30);
            $table->decimal('credit_limit', 20, 6)->default('0.000000');
            $table->json('tags')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->index(['company_id', 'is_customer', 'is_supplier']);
        });

        // Shared Master Data: Products, Categories, Price Lists
        Schema::create('product_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('parent_id')->nullable();
            $table->string('name');
            $table->string('code', 32);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('category_id')->nullable();
            $table->string('sku', 64);
            $table->string('barcode', 64)->nullable()->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('product_type', 32)->default('storable'); // storable | consumable | service
            $table->string('uom', 32)->default('unit');
            $table->decimal('sale_price', 20, 6)->default('0.000000');
            $table->decimal('cost_price', 20, 6)->default('0.000000');
            $table->decimal('tax_rate_percent', 10, 4)->default('0.0000');
            $table->boolean('track_serial_lot')->default(false);
            $table->decimal('reorder_min_qty', 20, 6)->default('0.000000');
            $table->decimal('reorder_target_qty', 20, 6)->default('0.000000');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('category_id')->references('id')->on('product_categories')->nullOnDelete();
            $table->unique(['company_id', 'sku']);
        });

        // CRM: Pipelines, Stages, Leads & Opportunities
        Schema::create('crm_pipelines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('name');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('crm_stages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('pipeline_id');
            $table->string('name');
            $table->unsignedInteger('sequence')->default(10);
            $table->unsignedTinyInteger('probability')->default(20);
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->timestamps();

            $table->foreign('pipeline_id')->references('id')->on('crm_pipelines')->cascadeOnDelete();
        });

        Schema::create('crm_leads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('pipeline_id');
            $table->uuid('stage_id');
            $table->uuid('contact_id')->nullable();
            $table->uuid('assigned_user_id')->nullable();
            $table->string('type', 32)->default('opportunity'); // lead | opportunity
            $table->string('title');
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 64)->nullable();
            $table->decimal('expected_revenue', 20, 6)->default('0.000000');
            $table->unsignedTinyInteger('probability')->default(25);
            $table->unsignedTinyInteger('score')->default(50);
            $table->date('expected_close_date')->nullable();
            $table->string('lost_reason')->nullable();
            $table->string('status', 32)->default('open'); // open | won | lost
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('pipeline_id')->references('id')->on('crm_pipelines')->cascadeOnDelete();
            $table->foreign('stage_id')->references('id')->on('crm_stages');
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
            $table->foreign('assigned_user_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('crm_activities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('lead_id');
            $table->uuid('user_id')->nullable();
            $table->string('activity_type', 32); // call | meeting | email | note
            $table->string('summary');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('lead_id')->references('id')->on('crm_leads')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_activities');
        Schema::dropIfExists('crm_leads');
        Schema::dropIfExists('crm_stages');
        Schema::dropIfExists('crm_pipelines');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
        Schema::dropIfExists('contacts');
    }
};
