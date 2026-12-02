<?php

namespace Tests\Feature;

use App\Core\Shared\Decimal;
use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndustryVerticalsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CorePlatformSeeder::class);
    }

    private function adminToken(): string
    {
        return $this->postJson('/api/v1/auth/login', [
            'email' => 'admin@funaos.local',
            'password' => 'Admin@123456',
        ])->assertOk()->json('data.token');
    }

    public function test_healthcare_patient_and_clinical_encounter_workflow(): void
    {
        $token = $this->adminToken();

        $patient = $this->withToken($token)->postJson('/api/v1/healthcare/patients', [
            'mrn' => 'mrn-501',
            'full_name' => 'Aishath Hana',
            'blood_group' => 'A+',
            'allergies' => ['Penicillin'],
        ])->assertStatus(201)->assertJsonPath('data.mrn', 'MRN-501')->json('data');

        $encounter = $this->withToken($token)->postJson('/api/v1/healthcare/encounters', [
            'patient_id' => $patient['id'],
            'clinician_name' => 'Dr. Fathimath',
            'encounter_type' => 'outpatient',
            'chief_complaint' => 'Annual Wellness Exam',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->patchJson("/api/v1/healthcare/encounters/{$encounter['id']}", [
            'status' => 'completed',
            'diagnosis_code' => 'ICD-Z00.0',
            'clinical_notes' => 'Vitals normal.',
        ])->assertOk()->assertJsonPath('data.status', 'completed');
    }

    public function test_education_course_enrollment_and_grading_workflow(): void
    {
        $token = $this->adminToken();

        $course = $this->withToken($token)->postJson('/api/v1/education/courses', [
            'course_code' => 'cs-401',
            'title' => 'Enterprise Systems Architecture',
            'credits' => 4,
            'tuition_fee' => 850,
            'instructor_name' => 'Prof. Naseer',
        ])->assertStatus(201)->assertJsonPath('data.course_code', 'CS-401')->json('data');

        $enrollment = $this->withToken($token)->postJson("/api/v1/education/courses/{$course['id']}/enrollments", [
            'student_id_code' => 'stu-900',
            'student_name' => 'Mohamed Rayyan',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->patchJson("/api/v1/education/enrollments/{$enrollment['id']}", [
            'status' => 'completed',
            'attendance_percent' => 96.5,
            'grade_letter' => 'A',
        ])->assertOk()->assertJsonPath('data.grade_letter', 'A');
    }

    public function test_ngo_grants_enforce_restricted_fund_cap_deterministically(): void
    {
        $token = $this->adminToken();

        $grant = $this->withToken($token)->postJson('/api/v1/grants/programs', [
            'grant_code' => 'grt-2026-water',
            'title' => 'Island Solar Desalination',
            'donor_name' => 'Nordic Aid Fund',
            'total_awarded' => 10000,
            'currency_code' => 'USD',
            'start_date' => '2026-01-01',
            'restricted' => true,
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson("/api/v1/grants/programs/{$grant['id']}/disbursements", [
            'purpose' => 'RO Membrane Units',
            'beneficiary_name' => 'Atoll Council',
            'amount' => 6500,
        ])->assertStatus(201);

        // Over-disbursement beyond remaining $3,500 must fail deterministically
        $this->withToken($token)->postJson("/api/v1/grants/programs/{$grant['id']}/disbursements", [
            'purpose' => 'Overbudget Item',
            'beneficiary_name' => 'Atoll Council',
            'amount' => 4000,
        ])->assertStatus(422)->assertJsonPath('error.code', 'GRANT_FUNDS_EXCEEDED');

        $overview = $this->withToken($token)->getJson('/api/v1/grants/overview')->assertOk()->json('data');
        $this->assertSame(0, Decimal::comp((string) $overview[0]['remaining_balance'], '3500'));
    }
}
