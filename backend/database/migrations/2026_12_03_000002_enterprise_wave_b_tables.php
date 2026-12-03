<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_timesheets', function (Blueprint $table) {
            if (! Schema::hasColumn('project_timesheets', 'invoice_id')) {
                $table->uuid('invoice_id')->nullable()->after('description')->index();
            }
        });

        Schema::table('expense_claims', function (Blueprint $table) {
            if (! Schema::hasColumn('expense_claims', 'project_id')) {
                $table->uuid('project_id')->nullable()->after('category');
                $table->string('receipt_ref', 255)->nullable()->after('description');
            }
        });

        Schema::table('channel_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('channel_messages', 'parent_message_id')) {
                $table->uuid('parent_message_id')->nullable()->after('user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('channel_messages', function (Blueprint $table) {
            if (Schema::hasColumn('channel_messages', 'parent_message_id')) {
                $table->dropColumn('parent_message_id');
            }
        });

        Schema::table('expense_claims', function (Blueprint $table) {
            if (Schema::hasColumn('expense_claims', 'project_id')) {
                $table->dropColumn(['project_id', 'receipt_ref']);
            }
        });

        Schema::table('project_timesheets', function (Blueprint $table) {
            if (Schema::hasColumn('project_timesheets', 'invoice_id')) {
                $table->dropColumn('invoice_id');
            }
        });
    }
};
