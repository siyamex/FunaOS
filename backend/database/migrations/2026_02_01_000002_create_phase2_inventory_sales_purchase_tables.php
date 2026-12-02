<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Inventory & Warehouses
        Schema::create('warehouses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 32);
            $table->string('name');
            $table->string('address')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('warehouse_id');
            $table->string('code', 32);
            $table->string('name');
            $table->string('location_type', 32)->default('internal'); // internal | vendor | customer | adjustment
            $table->timestamps();

            $table->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
            $table->unique(['warehouse_id', 'code']);
        });

        Schema::create('stock_quants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('product_id');
            $table->uuid('warehouse_id');
            $table->uuid('location_id');
            $table->string('lot_serial', 64)->default('');
            $table->date('expiry_date')->nullable();
            $table->decimal('quantity_on_hand', 20, 6)->default('0.000000');
            $table->decimal('quantity_reserved', 20, 6)->default('0.000000');
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
            $table->foreign('location_id')->references('id')->on('stock_locations')->cascadeOnDelete();
            $table->unique(['location_id', 'product_id', 'lot_serial'], 'stock_quants_unique_lot');
        });

        Schema::create('stock_moves', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('reference', 64);
            $table->uuid('product_id');
            $table->uuid('warehouse_id');
            $table->uuid('location_id');
            $table->string('move_type', 32); // receipt | delivery | transfer | adjustment
            $table->decimal('quantity_delta', 20, 6);
            $table->decimal('unit_cost', 20, 6)->default('0.000000');
            $table->string('lot_serial', 64)->default('');
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->string('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->cascadeOnDelete();
            $table->foreign('location_id')->references('id')->on('stock_locations')->cascadeOnDelete();
            $table->index(['company_id', 'product_id', 'created_at']);
        });

        // Sales: Quotations & Sales Orders
        Schema::create('sales_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('order_number', 64);
            $table->unsignedInteger('version')->default(1);
            $table->uuid('contact_id');
            $table->uuid('opportunity_id')->nullable();
            $table->uuid('warehouse_id')->nullable();
            $table->string('status', 32)->default('draft'); // draft | sent | approved | confirmed | delivered | invoiced | cancelled
            $table->date('order_date');
            $table->date('valid_until')->nullable();
            $table->char('currency_code', 3)->default('USD');
            $table->decimal('subtotal', 20, 6)->default('0.000000');
            $table->decimal('tax_total', 20, 6)->default('0.000000');
            $table->decimal('grand_total', 20, 6)->default('0.000000');
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('contact_id')->references('id')->on('contacts');
            $table->foreign('opportunity_id')->references('id')->on('crm_leads')->nullOnDelete();
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->nullOnDelete();
            $table->unique(['company_id', 'order_number']);
        });

        Schema::create('sales_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('sales_order_id');
            $table->uuid('product_id');
            $table->string('description');
            $table->decimal('quantity', 20, 6);
            $table->decimal('delivered_quantity', 20, 6)->default('0.000000');
            $table->decimal('invoiced_quantity', 20, 6)->default('0.000000');
            $table->decimal('unit_price', 20, 6);
            $table->decimal('discount_percent', 10, 4)->default('0.0000');
            $table->decimal('tax_rate_percent', 10, 4)->default('0.0000');
            $table->decimal('line_subtotal', 20, 6);
            $table->decimal('line_tax', 20, 6);
            $table->decimal('line_total', 20, 6);
            $table->timestamps();

            $table->foreign('sales_order_id')->references('id')->on('sales_orders')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products');
        });

        // Purchase & Procurement
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('po_number', 64);
            $table->uuid('supplier_id');
            $table->uuid('warehouse_id')->nullable();
            $table->string('status', 32)->default('request'); // request | rfq | approved | ordered | received | billed | cancelled
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->char('currency_code', 3)->default('USD');
            $table->decimal('subtotal', 20, 6)->default('0.000000');
            $table->decimal('tax_total', 20, 6)->default('0.000000');
            $table->decimal('grand_total', 20, 6)->default('0.000000');
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('supplier_id')->references('id')->on('contacts');
            $table->foreign('warehouse_id')->references('id')->on('warehouses')->nullOnDelete();
            $table->unique(['company_id', 'po_number']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('purchase_order_id');
            $table->uuid('product_id');
            $table->string('description');
            $table->decimal('quantity', 20, 6);
            $table->decimal('received_quantity', 20, 6)->default('0.000000');
            $table->decimal('billed_quantity', 20, 6)->default('0.000000');
            $table->decimal('unit_cost', 20, 6);
            $table->decimal('tax_rate_percent', 10, 4)->default('0.0000');
            $table->decimal('line_subtotal', 20, 6);
            $table->decimal('line_tax', 20, 6);
            $table->decimal('line_total', 20, 6);
            $table->timestamps();

            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
        Schema::dropIfExists('sales_order_lines');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('stock_moves');
        Schema::dropIfExists('stock_quants');
        Schema::dropIfExists('stock_locations');
        Schema::dropIfExists('warehouses');
    }
};
