<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 5: Projects & Timesheets
        Schema::create('projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 32);
            $table->string('name');
            $table->uuid('contact_id')->nullable();
            $table->uuid('manager_user_id')->nullable();
            $table->string('status', 32)->default('active'); // planning | active | on_hold | completed
            $table->decimal('budget_amount', 20, 6)->default('0.000000');
            $table->decimal('hourly_rate', 20, 6)->default('75.000000');
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('project_tasks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('project_id');
            $table->uuid('parent_task_id')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('stage', 32)->default('todo'); // todo | in_progress | review | done
            $table->string('priority', 16)->default('medium'); // low | medium | high | urgent
            $table->uuid('assignee_user_id')->nullable();
            $table->decimal('estimated_hours', 10, 2)->default('0.00');
            $table->date('due_date')->nullable();
            $table->timestamps();

            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
        });

        Schema::create('project_timesheets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('project_id');
            $table->uuid('task_id')->nullable();
            $table->uuid('user_id');
            $table->date('work_date');
            $table->decimal('hours', 10, 2);
            $table->boolean('is_billable')->default(true);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->foreign('task_id')->references('id')->on('project_tasks')->nullOnDelete();
        });

        // Phase 5: Helpdesk & Support
        Schema::create('helpdesk_tickets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('ticket_number', 64);
            $table->uuid('contact_id')->nullable();
            $table->uuid('assigned_user_id')->nullable();
            $table->string('subject');
            $table->text('description');
            $table->string('priority', 16)->default('medium'); // low | medium | high | urgent
            $table->string('stage', 32)->default('new'); // new | in_progress | waiting_customer | resolved | closed
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->unsignedTinyInteger('csat_rating')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'ticket_number']);
        });

        Schema::create('helpdesk_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('ticket_id');
            $table->uuid('user_id')->nullable();
            $table->boolean('is_internal')->default(false);
            $table->text('body');
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('helpdesk_tickets')->cascadeOnDelete();
        });

        // Phase 5: Point of Sale (POS) with Conflict-Safe Idempotent Sync
        Schema::create('pos_shifts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('terminal_code', 32);
            $table->uuid('cashier_user_id');
            $table->uuid('warehouse_id');
            $table->string('status', 16)->default('open'); // open | closed
            $table->decimal('opening_cash', 20, 6)->default('0.000000');
            $table->decimal('closing_cash', 20, 6)->nullable();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pos_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('pos_shift_id');
            $table->string('client_tx_id', 64); // idempotency key for offline-first sync
            $table->string('receipt_number', 64);
            $table->uuid('contact_id')->nullable();
            $table->string('payment_method', 32)->default('card'); // cash | card | split
            $table->decimal('subtotal', 20, 6);
            $table->decimal('tax_total', 20, 6);
            $table->decimal('grand_total', 20, 6);
            $table->uuid('invoice_id')->nullable();
            $table->string('status', 16)->default('completed');
            $table->timestamps();

            $table->foreign('pos_shift_id')->references('id')->on('pos_shifts');
            $table->unique(['company_id', 'client_tx_id']);
            $table->unique(['company_id', 'receipt_number']);
        });

        // Phase 5: Manufacturing & MRP
        Schema::create('work_centers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 32);
            $table->string('name');
            $table->decimal('cost_per_hour', 20, 6)->default('50.000000');
            $table->timestamps();

            $table->unique(['company_id', 'code']);
        });

        Schema::create('bills_of_materials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('code', 32);
            $table->uuid('product_id'); // finished product
            $table->decimal('quantity', 20, 6)->default('1.000000');
            $table->timestamps();

            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['company_id', 'code']);
        });

        Schema::create('bom_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('bom_id');
            $table->uuid('component_product_id');
            $table->decimal('quantity', 20, 6);
            $table->timestamps();

            $table->foreign('bom_id')->references('id')->on('bills_of_materials')->cascadeOnDelete();
            $table->foreign('component_product_id')->references('id')->on('products');
        });

        Schema::create('manufacturing_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('mo_number', 64);
            $table->uuid('bom_id');
            $table->uuid('product_id');
            $table->uuid('warehouse_id');
            $table->uuid('work_center_id')->nullable();
            $table->decimal('quantity_to_produce', 20, 6);
            $table->decimal('quantity_produced', 20, 6)->default('0.000000');
            $table->string('status', 32)->default('planned'); // planned | in_progress | done | cancelled
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->foreign('bom_id')->references('id')->on('bills_of_materials');
            $table->foreign('product_id')->references('id')->on('products');
            $table->unique(['company_id', 'mo_number']);
        });

        // Phase 5: Documents & Knowledge Wiki
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('folder', 120)->default('General');
            $table->string('title');
            $table->string('doc_type', 32)->default('wiki'); // wiki | policy | contract | template
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 32)->default('draft'); // draft | approved | archived
            $table->longText('content');
            $table->json('tags')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
        Schema::dropIfExists('manufacturing_orders');
        Schema::dropIfExists('bom_lines');
        Schema::dropIfExists('bills_of_materials');
        Schema::dropIfExists('work_centers');
        Schema::dropIfExists('pos_orders');
        Schema::dropIfExists('pos_shifts');
        Schema::dropIfExists('helpdesk_comments');
        Schema::dropIfExists('helpdesk_tickets');
        Schema::dropIfExists('project_timesheets');
        Schema::dropIfExists('project_tasks');
        Schema::dropIfExists('projects');
    }
};
