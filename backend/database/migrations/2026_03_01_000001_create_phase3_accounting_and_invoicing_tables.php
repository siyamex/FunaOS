<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 3: Double-Entry Accounting Engine
        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 32);
            $table->string('name');
            $table->string('type', 32); // asset | liability | equity | revenue | expense
            $table->string('sub_type', 64)->nullable(); // receivable | payable | bank | cash | tax | inventory | fixed_asset | cogs
            $table->char('currency_code', 3)->default('USD');
            $table->boolean('is_reconcilable')->default(false);
            $table->boolean('is_system')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 16);
            $table->string('name');
            $table->string('type', 32); // sales | purchase | bank | cash | general
            $table->uuid('default_account_id')->nullable();
            $table->timestamps();

            $table->foreign('default_account_id')->references('id')->on('accounts')->nullOnDelete();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('name', 64);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 32)->default('open'); // open | closed
            $table->uuid('closed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('journal_id');
            $table->string('entry_number', 64);
            $table->date('entry_date')->index();
            $table->string('reference')->nullable();
            $table->string('status', 32)->default('draft'); // draft | posted | reversed
            $table->string('source_type', 64)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->uuid('reversed_entry_id')->nullable();
            $table->decimal('total_debit', 20, 6)->default('0.000000');
            $table->decimal('total_credit', 20, 6)->default('0.000000');
            $table->uuid('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals');
            $table->unique(['company_id', 'entry_number']);
            $table->index(['company_id', 'source_type', 'source_id']);
        });

        Schema::create('journal_entry_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('journal_entry_id');
            $table->uuid('account_id');
            $table->uuid('contact_id')->nullable();
            $table->string('description');
            $table->decimal('debit', 20, 6)->default('0.000000');
            $table->decimal('credit', 20, 6)->default('0.000000');
            $table->string('cost_center', 64)->nullable();
            $table->boolean('reconciled')->default(false);
            $table->timestamps();

            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->cascadeOnDelete();
            $table->foreign('account_id')->references('id')->on('accounts');
            $table->foreign('contact_id')->references('id')->on('contacts')->nullOnDelete();
        });

        // Phase 2/3 Bridge: Invoicing & Payments
        Schema::create('invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('invoice_number', 64);
            $table->string('invoice_type', 32); // customer_invoice | customer_credit_note | supplier_bill | supplier_debit_note
            $table->uuid('contact_id');
            $table->uuid('sales_order_id')->nullable();
            $table->uuid('purchase_order_id')->nullable();
            $table->uuid('journal_entry_id')->nullable();
            $table->string('status', 32)->default('draft'); // draft | posted | partial | paid | cancelled
            $table->date('issue_date');
            $table->date('due_date');
            $table->char('currency_code', 3)->default('USD');
            $table->decimal('subtotal', 20, 6)->default('0.000000');
            $table->decimal('tax_total', 20, 6)->default('0.000000');
            $table->decimal('grand_total', 20, 6)->default('0.000000');
            $table->decimal('amount_paid', 20, 6)->default('0.000000');
            $table->decimal('amount_due', 20, 6)->default('0.000000');
            $table->text('notes')->nullable();
            $table->uuid('posted_by')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('contact_id')->references('id')->on('contacts');
            $table->foreign('sales_order_id')->references('id')->on('sales_orders')->nullOnDelete();
            $table->foreign('purchase_order_id')->references('id')->on('purchase_orders')->nullOnDelete();
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'invoice_number']);
        });

        Schema::create('invoice_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('invoice_id');
            $table->uuid('product_id')->nullable();
            $table->uuid('account_id')->nullable();
            $table->string('description');
            $table->decimal('quantity', 20, 6);
            $table->decimal('unit_price', 20, 6);
            $table->decimal('tax_rate_percent', 10, 4)->default('0.0000');
            $table->decimal('line_subtotal', 20, 6);
            $table->decimal('line_tax', 20, 6);
            $table->decimal('line_total', 20, 6);
            $table->timestamps();

            $table->foreign('invoice_id')->references('id')->on('invoices')->cascadeOnDelete();
            $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            $table->foreign('account_id')->references('id')->on('accounts')->nullOnDelete();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('payment_number', 64);
            $table->string('direction', 16); // inbound | outbound
            $table->uuid('contact_id');
            $table->uuid('invoice_id')->nullable();
            $table->uuid('journal_id');
            $table->uuid('journal_entry_id')->nullable();
            $table->date('payment_date');
            $table->char('currency_code', 3)->default('USD');
            $table->decimal('amount', 20, 6);
            $table->string('method', 32)->default('bank_transfer'); // bank_transfer | cash | card | gateway
            $table->string('reference')->nullable();
            $table->string('status', 32)->default('posted');
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('contact_id')->references('id')->on('contacts');
            $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
            $table->foreign('journal_id')->references('id')->on('journals');
            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'payment_number']);
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('journal_id');
            $table->date('transaction_date');
            $table->string('description');
            $table->string('reference')->nullable();
            $table->decimal('amount', 20, 6); // positive credit/deposit, negative debit/withdrawal
            $table->boolean('is_reconciled')->default(false);
            $table->uuid('matched_payment_id')->nullable();
            $table->timestamps();

            $table->foreign('journal_id')->references('id')->on('journals')->cascadeOnDelete();
            $table->foreign('matched_payment_id')->references('id')->on('payments')->nullOnDelete();
        });

        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('asset_code', 32);
            $table->string('name');
            $table->date('acquisition_date');
            $table->decimal('acquisition_cost', 20, 6);
            $table->decimal('salvage_value', 20, 6)->default('0.000000');
            $table->unsignedInteger('useful_life_months')->default(36);
            $table->decimal('accumulated_depreciation', 20, 6)->default('0.000000');
            $table->string('status', 32)->default('active'); // active | disposed
            $table->timestamps();

            $table->unique(['company_id', 'asset_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_lines');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('journal_entry_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('fiscal_periods');
        Schema::dropIfExists('journals');
        Schema::dropIfExists('accounts');
    }
};
