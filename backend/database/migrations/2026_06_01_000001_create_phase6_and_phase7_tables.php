<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 6: AI Orchestration & Tool Audit Logs
        Schema::create('ai_provider_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->string('provider', 32); // openai | gemini | anthropic | openai_compatible
            $table->string('model_name', 120);
            $table->string('endpoint_url')->nullable();
            $table->text('api_key_encrypted')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('ai_action_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->uuid('user_id')->index();
            $table->text('prompt');
            $table->string('tool_name', 120)->nullable();
            $table->string('risk_tier', 32)->default('read_only'); // read_only | low_risk | financial_or_external | destructive
            $table->json('tool_arguments')->nullable();
            $table->string('status', 32)->default('executed'); // preview_pending_approval | executed | rejected | denied
            $table->json('result_payload')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        // Phase 6: Visual Workflow Automation Engine
        Schema::create('workflows', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->string('name');
            $table->string('trigger_event', 120); // e.g. invoice.overdue | employee.hired | manual
            $table->json('nodes'); // ordered node definitions
            $table->unsignedInteger('version')->default(1);
            $table->boolean('is_published')->default(false);
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('workflow_executions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('workflow_id');
            $table->string('idempotency_key', 128)->nullable();
            $table->boolean('is_dry_run')->default(false);
            $table->string('status', 32)->default('completed'); // running | completed | failed
            $table->json('trigger_payload')->nullable();
            $table->json('step_logs')->nullable();
            $table->timestamps();

            $table->foreign('workflow_id')->references('id')->on('workflows')->cascadeOnDelete();
            $table->unique(['workflow_id', 'idempotency_key']);
        });

        // Phase 6: Visual No-Code Application Builder
        Schema::create('custom_apps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->string('slug', 64);
            $table->string('name');
            $table->text('description')->nullable();
            $table->json('fields_schema'); // [{name, label, type, required, options}]
            $table->string('default_view', 32)->default('list'); // list | kanban
            $table->unsignedInteger('version')->default(1);
            $table->string('environment', 16)->default('published'); // dev | published
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'slug']);
        });

        Schema::create('custom_app_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('custom_app_id');
            $table->json('data');
            $table->uuid('created_by')->nullable();
            $table->timestamps();

            $table->foreign('custom_app_id')->references('id')->on('custom_apps')->cascadeOnDelete();
        });

        // Phase 6: Custom Report Builder
        Schema::create('saved_reports', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->string('name');
            $table->string('data_source', 64); // invoices | sales_orders | purchase_orders | employees | stock_quants
            $table->json('config'); // columns, filters, group_by, aggregate
            $table->uuid('created_by')->nullable();
            $table->timestamps();
        });

        // Phase 7: Marketplace & SaaS Billing
        Schema::create('marketplace_listings', function (Blueprint $table) {
            $table->string('slug', 64)->primary();
            $table->string('name');
            $table->string('kind', 32); // app | industry_pack | localization_pack | theme
            $table->string('publisher');
            $table->boolean('is_verified')->default(true);
            $table->string('version', 32);
            $table->decimal('price_monthly', 10, 2)->default('0.00');
            $table->decimal('rating', 3, 2)->default('4.90');
            $table->text('description');
            $table->json('package_payload')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_marketplace_installs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->string('listing_slug', 64);
            $table->string('installed_version', 32);
            $table->string('license_status', 32)->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'listing_slug']);
        });

        Schema::create('saas_subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->unique();
            $table->string('plan_code', 32); // starter | growth | enterprise
            $table->string('status', 32)->default('active'); // trial | active | past_due | suspended | cancelled
            $table->unsignedInteger('max_users')->default(100);
            $table->unsignedInteger('max_companies')->default(10);
            $table->decimal('monthly_price', 10, 2)->default('0.00');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_ends_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saas_subscriptions');
        Schema::dropIfExists('tenant_marketplace_installs');
        Schema::dropIfExists('marketplace_listings');
        Schema::dropIfExists('saved_reports');
        Schema::dropIfExists('custom_app_records');
        Schema::dropIfExists('custom_apps');
        Schema::dropIfExists('workflow_executions');
        Schema::dropIfExists('workflows');
        Schema::dropIfExists('ai_action_logs');
        Schema::dropIfExists('ai_provider_configs');
    }
};
