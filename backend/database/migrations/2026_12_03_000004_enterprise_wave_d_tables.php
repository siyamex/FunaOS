<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('contacts') && ! Schema::hasColumn('contacts', 'loyalty_points')) {
            Schema::table('contacts', function (Blueprint $table) {
                $table->integer('loyalty_points')->default(0)->after('credit_limit');
            });
        }

        if (Schema::hasTable('pos_orders')) {
            Schema::table('pos_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('pos_orders', 'cash_amount')) {
                    $table->decimal('cash_amount', 18, 6)->nullable()->after('payment_method');
                }
                if (! Schema::hasColumn('pos_orders', 'card_amount')) {
                    $table->decimal('card_amount', 18, 6)->nullable()->after('cash_amount');
                }
                if (! Schema::hasColumn('pos_orders', 'refunded_amount')) {
                    $table->decimal('refunded_amount', 18, 6)->default(0)->after('grand_total');
                }
            });
        }

        if (Schema::hasTable('ecommerce_coupons')) {
            Schema::table('ecommerce_coupons', function (Blueprint $table) {
                if (! Schema::hasColumn('ecommerce_coupons', 'discount_type')) {
                    $table->string('discount_type', 20)->default('percent')->after('code');
                }
                if (! Schema::hasColumn('ecommerce_coupons', 'discount_amount')) {
                    $table->decimal('discount_amount', 18, 6)->nullable()->after('discount_percent');
                }
                if (! Schema::hasColumn('ecommerce_coupons', 'expires_at')) {
                    $table->timestamp('expires_at')->nullable()->after('is_active');
                }
                if (! Schema::hasColumn('ecommerce_coupons', 'max_uses')) {
                    $table->integer('max_uses')->nullable()->after('usage_count');
                }
            });
        }

        if (Schema::hasTable('ecommerce_orders')) {
            Schema::table('ecommerce_orders', function (Blueprint $table) {
                if (! Schema::hasColumn('ecommerce_orders', 'shipping_address')) {
                    $table->text('shipping_address')->nullable()->after('status');
                }
                if (! Schema::hasColumn('ecommerce_orders', 'shipping_carrier')) {
                    $table->string('shipping_carrier', 64)->nullable()->after('shipping_address');
                }
                if (! Schema::hasColumn('ecommerce_orders', 'tracking_number')) {
                    $table->string('tracking_number', 120)->nullable()->after('shipping_carrier');
                }
            });
        }

        if (! Schema::hasTable('ecommerce_carts')) {
            Schema::create('ecommerce_carts', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('tenant_id')->index();
                $table->uuid('company_id')->index();
                $table->string('session_key', 120)->index();
                $table->string('customer_email')->nullable();
                $table->json('items');
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('marketing_campaigns')) {
            Schema::table('marketing_campaigns', function (Blueprint $table) {
                if (! Schema::hasColumn('marketing_campaigns', 'scheduled_at')) {
                    $table->timestamp('scheduled_at')->nullable()->after('sent_at');
                }
                if (! Schema::hasColumn('marketing_campaigns', 'utm_source')) {
                    $table->string('utm_source', 64)->nullable()->after('channel');
                }
                if (! Schema::hasColumn('marketing_campaigns', 'utm_campaign')) {
                    $table->string('utm_campaign', 120)->nullable()->after('utm_source');
                }
            });
        }

        if (Schema::hasTable('healthcare_encounters')) {
            Schema::table('healthcare_encounters', function (Blueprint $table) {
                if (! Schema::hasColumn('healthcare_encounters', 'vitals')) {
                    $table->json('vitals')->nullable()->after('clinical_notes');
                }
                if (! Schema::hasColumn('healthcare_encounters', 'soap_notes')) {
                    $table->json('soap_notes')->nullable()->after('vitals');
                }
                if (! Schema::hasColumn('healthcare_encounters', 'prescriptions')) {
                    $table->json('prescriptions')->nullable()->after('soap_notes');
                }
                if (! Schema::hasColumn('healthcare_encounters', 'invoice_id')) {
                    $table->uuid('invoice_id')->nullable()->after('prescriptions');
                }
            });
        }

        if (Schema::hasTable('education_courses') && ! Schema::hasColumn('education_courses', 'term_code')) {
            Schema::table('education_courses', function (Blueprint $table) {
                $table->string('term_code', 32)->nullable()->after('department_name');
            });
        }

        if (Schema::hasTable('education_enrollments') && ! Schema::hasColumn('education_enrollments', 'invoice_id')) {
            Schema::table('education_enrollments', function (Blueprint $table) {
                $table->uuid('invoice_id')->nullable()->after('grade_letter');
            });
        }

        if (! Schema::hasTable('grant_budget_lines')) {
            Schema::create('grant_budget_lines', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('tenant_id')->index();
                $table->uuid('company_id')->index();
                $table->uuid('grant_program_id')->index();
                $table->string('category', 120);
                $table->decimal('allocated_amount', 18, 6);
                $table->decimal('spent_amount', 18, 6)->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('grant_disbursements')) {
            Schema::table('grant_disbursements', function (Blueprint $table) {
                if (! Schema::hasColumn('grant_disbursements', 'budget_line_id')) {
                    $table->uuid('budget_line_id')->nullable()->after('grant_program_id');
                }
                if (! Schema::hasColumn('grant_disbursements', 'journal_entry_id')) {
                    $table->uuid('journal_entry_id')->nullable()->after('reference_code');
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('grant_budget_lines');
        Schema::dropIfExists('ecommerce_carts');
    }
};
