<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('webhook_deliveries')) {
            Schema::create('webhook_deliveries', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('tenant_id')->index();
                $table->uuid('company_id')->nullable()->index();
                $table->uuid('webhook_endpoint_id')->index();
                $table->string('event_name', 120);
                $table->json('payload')->nullable();
                $table->integer('status_code')->default(0);
                $table->boolean('delivered')->default(false);
                $table->text('response_excerpt')->nullable();
                $table->text('error_message')->nullable();
                $table->timestamp('delivered_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('import_batches') && ! Schema::hasColumn('import_batches', 'created_record_ids')) {
            Schema::table('import_batches', function (Blueprint $table) {
                $table->json('created_record_ids')->nullable()->after('committed_count');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');

        if (Schema::hasTable('import_batches') && Schema::hasColumn('import_batches', 'created_record_ids')) {
            Schema::table('import_batches', function (Blueprint $table) {
                $table->dropColumn('created_record_ids');
            });
        }
    }
};
