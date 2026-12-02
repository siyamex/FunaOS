<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modules', function (Blueprint $table) {
            $table->string('slug', 64)->primary();
            $table->string('name');
            $table->string('version', 32);
            $table->string('category', 64);
            $table->text('description')->nullable();
            $table->string('icon', 64)->default('box');
            $table->boolean('is_core')->default(false);
            $table->json('dependencies')->nullable();
            $table->json('manifest')->nullable();
            $table->json('changelog')->nullable();
            $table->timestamps();
        });

        Schema::create('tenant_modules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('module_slug', 64);
            $table->string('status', 32)->default('installed_disabled'); // installed_disabled | enabled | uninstalled_retained
            $table->string('installed_version', 32);
            $table->json('config')->nullable();
            $table->timestamp('installed_at')->nullable();
            $table->timestamp('enabled_at')->nullable();
            $table->timestamp('disabled_at')->nullable();
            $table->timestamp('uninstalled_at')->nullable();
            $table->uuid('installed_by')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('module_slug')->references('slug')->on('modules')->cascadeOnDelete();
            $table->unique(['tenant_id', 'module_slug']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->uuid('actor_id')->nullable()->index();
            $table->string('actor_email')->nullable();
            $table->string('event', 128)->index();
            $table->string('auditable_type', 128)->nullable();
            $table->string('auditable_id', 64)->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->char('prev_hash', 64)->nullable();
            $table->char('record_hash', 64)->index();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['tenant_id', 'auditable_type', 'auditable_id']);
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->uuid('user_id')->index();
            $table->string('type', 64);
            $table->string('severity', 16)->default('info'); // info | success | warning | critical
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('action_url')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('tenant_id')->nullable()->index();
            $table->uuid('company_id')->nullable()->index();
            $table->uuid('user_id')->nullable()->index();
            $table->string('group', 64)->default('general');
            $table->string('key', 128);
            $table->json('value')->nullable();
            $table->boolean('is_encrypted')->default(false);
            $table->uuid('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'company_id', 'user_id', 'group', 'key'], 'settings_scope_key_unique');
        });

        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->nullable()->index();
            $table->string('name');
            $table->string('url');
            $table->json('events');
            $table->text('secret_encrypted')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_triggered_at')->nullable();
            $table->unsignedInteger('last_status_code')->nullable();
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_endpoints');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('tenant_modules');
        Schema::dropIfExists('modules');
    }
};
