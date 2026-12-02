<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('healthcare_patients', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('mrn', 40);
            $table->string('full_name');
            $table->date('date_of_birth')->nullable();
            $table->string('gender', 32)->nullable();
            $table->string('phone', 64)->nullable();
            $table->string('blood_group', 16)->nullable();
            $table->jsonb('allergies')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'mrn']);
        });

        Schema::create('healthcare_encounters', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->foreignUuid('patient_id')->constrained('healthcare_patients')->cascadeOnDelete();
            $table->string('clinician_name');
            $table->string('encounter_type', 32)->default('outpatient');
            $table->string('status', 32)->default('scheduled');
            $table->dateTime('scheduled_at')->nullable();
            $table->string('chief_complaint', 255);
            $table->text('clinical_notes')->nullable();
            $table->string('diagnosis_code', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('education_courses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('course_code', 40);
            $table->string('title');
            $table->string('department_name', 120)->nullable();
            $table->unsignedInteger('credits')->default(3);
            $table->decimal('tuition_fee', 18, 6)->default(0);
            $table->string('instructor_name');
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'course_code']);
        });

        Schema::create('education_enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->foreignUuid('course_id')->constrained('education_courses')->cascadeOnDelete();
            $table->string('student_id_code', 40);
            $table->string('student_name');
            $table->string('status', 32)->default('enrolled');
            $table->decimal('attendance_percent', 5, 2)->default(100.00);
            $table->string('grade_letter', 16)->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'student_id_code']);
        });

        Schema::create('grant_programs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->string('grant_code', 40);
            $table->string('title');
            $table->string('donor_name');
            $table->decimal('total_awarded', 18, 6);
            $table->decimal('total_disbursed', 18, 6)->default(0);
            $table->string('currency_code', 3)->default('USD');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->boolean('restricted')->default(true);
            $table->string('status', 32)->default('active');
            $table->timestamps();

            $table->unique(['company_id', 'grant_code']);
        });

        Schema::create('grant_disbursements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->index();
            $table->uuid('company_id')->index();
            $table->foreignUuid('grant_program_id')->constrained('grant_programs')->cascadeOnDelete();
            $table->string('purpose');
            $table->string('beneficiary_name');
            $table->decimal('amount', 18, 6);
            $table->date('disbursed_date');
            $table->string('reference_code', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grant_disbursements');
        Schema::dropIfExists('grant_programs');
        Schema::dropIfExists('education_enrollments');
        Schema::dropIfExists('education_courses');
        Schema::dropIfExists('healthcare_encounters');
        Schema::dropIfExists('healthcare_patients');
    }
};
