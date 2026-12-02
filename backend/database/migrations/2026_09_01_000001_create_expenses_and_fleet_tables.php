<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_claims', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('claim_number', 64);
            $table->uuid('user_id');
            $table->string('category', 64); // travel | meals | supplies | software | utilities
            $table->string('description');
            $table->date('expense_date');
            $table->decimal('amount', 20, 6);
            $table->char('currency_code', 3)->default('USD');
            $table->string('status', 32)->default('submitted'); // submitted | approved | posted | rejected
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'claim_number']);
        });

        Schema::create('fleet_vehicles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('plate_number', 32);
            $table->string('model_name');
            $table->unsignedInteger('odometer_km')->default(0);
            $table->string('status', 32)->default('active'); // active | maintenance | retired
            $table->timestamps();

            $table->unique(['company_id', 'plate_number']);
        });

        Schema::create('fleet_maintenance_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('vehicle_id');
            $table->date('service_date');
            $table->string('service_type', 64);
            $table->decimal('cost', 20, 6)->default('0.000000');
            $table->unsignedInteger('odometer_km')->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->foreign('vehicle_id')->references('id')->on('fleet_vehicles')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_maintenance_logs');
        Schema::dropIfExists('fleet_vehicles');
        Schema::dropIfExists('expense_claims');
    }
};
