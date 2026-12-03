<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (! Schema::hasColumn('contacts', 'addresses')) {
                $table->json('addresses')->nullable()->after('notes');
            }
        });

        Schema::table('price_lists', function (Blueprint $table) {
            if (! Schema::hasColumn('price_lists', 'valid_from')) {
                $table->date('valid_from')->nullable()->after('is_active');
                $table->date('valid_to')->nullable()->after('valid_from');
            }
        });

        Schema::table('fixed_assets', function (Blueprint $table) {
            if (! Schema::hasColumn('fixed_assets', 'disposed_at')) {
                $table->date('disposed_at')->nullable()->after('status');
                $table->decimal('disposal_amount', 20, 6)->nullable()->after('disposed_at');
            }
        });

        Schema::table('fleet_maintenance_logs', function (Blueprint $table) {
            if (! Schema::hasColumn('fleet_maintenance_logs', 'fuel_liters')) {
                $table->decimal('fuel_liters', 12, 2)->nullable()->after('odometer_km');
            }
        });

        if (! Schema::hasTable('recurring_journals')) {
            Schema::create('recurring_journals', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('tenant_id')->index();
                $table->uuid('company_id')->index();
                $table->uuid('journal_id');
                $table->string('name');
                $table->string('frequency', 24)->default('monthly');
                $table->date('next_run_date');
                $table->json('lines');
                $table->boolean('is_active')->default(true);
                $table->timestamp('last_run_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('recurring_journals');

        Schema::table('fleet_maintenance_logs', function (Blueprint $table) {
            if (Schema::hasColumn('fleet_maintenance_logs', 'fuel_liters')) {
                $table->dropColumn('fuel_liters');
            }
        });

        Schema::table('fixed_assets', function (Blueprint $table) {
            if (Schema::hasColumn('fixed_assets', 'disposed_at')) {
                $table->dropColumn(['disposed_at', 'disposal_amount']);
            }
        });

        Schema::table('price_lists', function (Blueprint $table) {
            if (Schema::hasColumn('price_lists', 'valid_from')) {
                $table->dropColumn(['valid_from', 'valid_to']);
            }
        });

        Schema::table('contacts', function (Blueprint $table) {
            if (Schema::hasColumn('contacts', 'addresses')) {
                $table->dropColumn('addresses');
            }
        });
    }
};
