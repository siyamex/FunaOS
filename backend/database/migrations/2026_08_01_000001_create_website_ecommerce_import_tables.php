<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Website Builder & CMS
        Schema::create('website_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('slug', 120);
            $table->string('title');
            $table->string('seo_title')->nullable();
            $table->text('seo_description')->nullable();
            $table->json('sections'); // ordered visual blocks [{id, type, heading, body, cta_text, cta_url}]
            $table->string('status', 16)->default('draft'); // draft | published
            $table->unsignedInteger('version')->default(1);
            $table->string('locale', 16)->default('en');
            $table->timestamps();

            $table->unique(['company_id', 'slug', 'locale']);
        });

        Schema::create('website_posts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('slug', 120);
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->longText('body');
            $table->string('status', 16)->default('draft'); // draft | published
            $table->timestamp('published_at')->nullable();
            $table->uuid('author_id')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'slug']);
        });

        // eCommerce Storefront
        Schema::create('ecommerce_coupons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 32);
            $table->decimal('discount_percent', 10, 4);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('usage_count')->default(0);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('ecommerce_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('order_number', 64);
            $table->uuid('contact_id');
            $table->uuid('sales_order_id')->nullable();
            $table->uuid('invoice_id')->nullable();
            $table->string('coupon_code', 32)->nullable();
            $table->decimal('subtotal', 20, 6);
            $table->decimal('discount_amount', 20, 6)->default('0.000000');
            $table->decimal('tax_total', 20, 6);
            $table->decimal('grand_total', 20, 6);
            $table->string('status', 32)->default('paid'); // pending | paid | fulfilled | cancelled
            $table->timestamps();

            $table->unique(['company_id', 'order_number']);
        });

        Schema::create('product_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('product_id');
            $table->string('author_name', 120);
            $table->unsignedTinyInteger('rating'); // 1..5
            $table->text('comment');
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
        });

        // Universal Data Migration Center
        Schema::create('import_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('entity_type', 32); // contacts | products
            $table->string('status', 32)->default('previewed'); // previewed | committed | failed
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('valid_rows')->default(0);
            $table->unsignedInteger('duplicate_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->json('preview_payload'); // validated rows + errors
            $table->unsignedInteger('committed_count')->default(0);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_batches');
        Schema::dropIfExists('product_reviews');
        Schema::dropIfExists('ecommerce_orders');
        Schema::dropIfExists('ecommerce_coupons');
        Schema::dropIfExists('website_posts');
        Schema::dropIfExists('website_pages');
    }
};
