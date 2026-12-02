<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 4: HR & Recruitment
        Schema::create('employees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('user_id')->nullable();
            $table->uuid('department_id')->nullable();
            $table->uuid('manager_id')->nullable();
            $table->string('employee_code', 32);
            $table->string('full_name');
            $table->string('work_email');
            $table->string('job_title', 120);
            $table->string('employment_type', 32)->default('full_time'); // full_time | part_time | contractor
            $table->string('status', 32)->default('active'); // onboarding | active | on_leave | terminated
            $table->date('hire_date');
            $table->date('contract_end_date')->nullable();
            $table->decimal('base_salary', 20, 6)->default('0.000000');
            $table->char('currency_code', 3)->default('USD');
            $table->decimal('annual_leave_balance_days', 10, 2)->default('20.00');
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('company_id')->references('id')->on('companies')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('department_id')->references('id')->on('departments')->nullOnDelete();
            $table->unique(['company_id', 'employee_code']);
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('employee_id');
            $table->date('work_date');
            $table->timestamp('check_in_at');
            $table->timestamp('check_out_at')->nullable();
            $table->decimal('worked_hours', 10, 2)->default('0.00');
            $table->decimal('overtime_hours', 10, 2)->default('0.00');
            $table->string('source', 32)->default('web'); // web | biometric | mobile
            $table->timestamps();

            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
            $table->index(['employee_id', 'work_date']);
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('employee_id');
            $table->string('leave_type', 32); // annual | sick | unpaid | parental
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('days_requested', 10, 2);
            $table->string('reason')->nullable();
            $table->string('status', 32)->default('pending'); // pending | approved | rejected
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->foreign('employee_id')->references('id')->on('employees')->cascadeOnDelete();
        });

        Schema::create('job_postings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('title');
            $table->uuid('department_id')->nullable();
            $table->string('employment_type', 32)->default('full_time');
            $table->string('status', 32)->default('open'); // open | closed
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('job_applicants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->uuid('job_posting_id');
            $table->string('full_name');
            $table->string('email');
            $table->string('stage', 32)->default('applied'); // applied | screening | interview | offer | hired | rejected
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('job_posting_id')->references('id')->on('job_postings')->cascadeOnDelete();
        });

        // Phase 4: Deterministic Payroll Engine
        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('run_number', 64);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 32)->default('draft'); // draft | approved | posted
            $table->decimal('total_gross', 20, 6)->default('0.000000');
            $table->decimal('total_deductions', 20, 6)->default('0.000000');
            $table->decimal('total_net', 20, 6)->default('0.000000');
            $table->uuid('journal_entry_id')->nullable();
            $table->uuid('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->foreign('journal_entry_id')->references('id')->on('journal_entries')->nullOnDelete();
            $table->unique(['company_id', 'run_number']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('payroll_run_id');
            $table->uuid('employee_id');
            $table->decimal('base_salary', 20, 6);
            $table->decimal('overtime_pay', 20, 6)->default('0.000000');
            $table->decimal('allowances', 20, 6)->default('0.000000');
            $table->decimal('gross_pay', 20, 6);
            $table->decimal('tax_deduction', 20, 6)->default('0.000000');
            $table->decimal('pension_deduction', 20, 6)->default('0.000000');
            $table->decimal('net_pay', 20, 6);
            $table->json('calculation_breakdown')->nullable();
            $table->timestamps();

            $table->foreign('payroll_run_id')->references('id')->on('payroll_runs')->cascadeOnDelete();
            $table->foreign('employee_id')->references('id')->on('employees');
            $table->unique(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
        Schema::dropIfExists('payroll_runs');
        Schema::dropIfExists('job_applicants');
        Schema::dropIfExists('job_postings');
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('employees');
    }
};
