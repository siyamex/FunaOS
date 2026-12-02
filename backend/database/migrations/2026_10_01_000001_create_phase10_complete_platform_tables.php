<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Marketing & Communications (Consent, Lists, Campaigns)
        Schema::create('marketing_lists', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('marketing_subscribers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('list_id');
            $table->string('email');
            $table->string('full_name')->nullable();
            $table->boolean('consented')->default(true);
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->foreign('list_id')->references('id')->on('marketing_lists')->cascadeOnDelete();
            $table->unique(['list_id', 'email']);
        });

        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('list_id');
            $table->string('name');
            $table->string('channel', 24)->default('email'); // email | sms | social
            $table->string('subject');
            $table->text('body');
            $table->string('status', 24)->default('draft'); // draft | sent
            $table->unsignedInteger('recipients_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->foreign('list_id')->references('id')->on('marketing_lists')->cascadeOnDelete();
        });

        // Enterprise Asset & Facility Management
        Schema::create('enterprise_assets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('asset_tag', 32);
            $table->string('name');
            $table->string('category', 64); // it_hardware | machinery | facility | medical
            $table->string('location')->nullable();
            $table->uuid('assigned_user_id')->nullable();
            $table->string('condition_status', 32)->default('operational'); // operational | maintenance | retired
            $table->date('next_maintenance_date')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'asset_tag']);
        });

        // Universal Collaboration: Record Comments & Team Channels
        Schema::create('record_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('entity_type', 64);
            $table->string('entity_id', 64);
            $table->uuid('user_id');
            $table->boolean('is_internal')->default(true);
            $table->text('body');
            $table->timestamps();

            $table->index(['company_id', 'entity_type', 'entity_id']);
        });

        Schema::create('team_channels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('name', 80);
            $table->string('description')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'name']);
        });

        Schema::create('channel_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('channel_id');
            $table->uuid('user_id');
            $table->text('body');
            $table->timestamps();

            $table->foreign('channel_id')->references('id')->on('team_channels')->cascadeOnDelete();
        });

        // Multi-Currency Exchange Rates
        Schema::create('currency_rates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->char('from_currency', 3);
            $table->char('to_currency', 3);
            $table->decimal('rate', 20, 6);
            $table->date('effective_date');
            $table->timestamps();

            $table->unique(['company_id', 'from_currency', 'to_currency', 'effective_date'], 'currency_rates_unique');
        });

        // Add binary storage attachment metadata to documents
        Schema::table('documents', function (Blueprint $table) {
            $table->string('file_path')->nullable()->after('content');
            $table->string('file_name')->nullable()->after('file_path');
            $table->string('mime_type', 120)->nullable()->after('file_name');
            $table->unsignedBigInteger('file_size_bytes')->nullable()->after('mime_type');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['file_path', 'file_name', 'mime_type', 'file_size_bytes']);
        });
        Schema::dropIfExists('currency_rates');
        Schema::dropIfExists('channel_messages');
        Schema::dropIfExists('team_channels');
        Schema::dropIfExists('record_comments');
        Schema::dropIfExists('enterprise_assets');
        Schema::dropIfExists('marketing_campaigns');
        Schema::dropIfExists('marketing_subscribers');
        Schema::dropIfExists('marketing_lists');
    }
};
