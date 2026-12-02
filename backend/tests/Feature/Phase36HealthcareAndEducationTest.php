<?php

namespace Tests\Feature;

use Database\Seeders\CorePlatformSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase36HealthcareAndEducationTest extends TestCase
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

    public function test_healthcare_patient_search_audited_update_and_encounters_csv_export(): void
    {
        $token = $this->adminToken();

        $p1 = $this->withToken($token)->postJson('/api/v1/healthcare/patients', [
            'mrn' => 'MRN-3601',
            'full_name' => '=Amina Clinic',
            'blood_group' => 'A+',
        ])->assertStatus(201)->json('data');

        $p2 = $this->withToken($token)->postJson('/api/v1/healthcare/patients', [
            'mrn' => 'MRN-3602',
            'full_name' => 'Bilal General',
            'blood_group' => 'O-',
        ])->assertStatus(201)->json('data');

        $enc1 = $this->withToken($token)->postJson('/api/v1/healthcare/encounters', [
            'patient_id' => $p1['id'],
            'clinician_name' => 'Dr. Zahra',
            'encounter_type' => 'outpatient',
            'chief_complaint' => '=Migraine follow-up',
        ])->assertStatus(201)->json('data');

        $this->withToken($token)->postJson('/api/v1/healthcare/encounters', [
            'patient_id' => $p2['id'],
            'clinician_name' => 'Dr. Yusuf',
            'encounter_type' => 'triage',
            'chief_complaint' => 'Routine annual exam',
        ])->assertStatus(201);

        $this->withToken($token)->patchJson("/api/v1/healthcare/encounters/{$enc1['id']}", [
            'status' => 'completed',
            'diagnosis_code' => 'ICD-G43',
        ])->assertOk();

        // Filter overview by MRN
        $filtered = $this->withToken($token)->getJson('/api/v1/healthcare/overview?q=MRN-3601')->assertOk()->json('data');
        $this->assertCount(1, $filtered['patients']);
        $this->assertSame('MRN-3601', $filtered['patients'][0]['mrn']);
        $this->assertCount(1, $filtered['encounters']);

        // Export filtered encounters CSV with formula neutralization
        $csvResp = $this->withToken($token)->get('/api/v1/healthcare/encounters/export?status=completed');
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('MRN-3601', $csv);
        $this->assertStringContainsString("'=Amina Clinic", $csv);
        $this->assertStringContainsString("'=Migraine follow-up", $csv);
        $this->assertStringNotContainsString('MRN-3602', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=healthcare.encounter.updated')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }

    public function test_education_duplicate_enrollment_guard_and_roster_csv_export(): void
    {
        $token = $this->adminToken();

        $course = $this->withToken($token)->postJson('/api/v1/education/courses', [
            'course_code' => 'CS-360',
            'title' => 'Enterprise Databases',
            'credits' => 4,
            'tuition_fee' => 600,
            'instructor_name' => 'Prof. Tariq',
        ])->assertStatus(201)->json('data');

        $enr = $this->withToken($token)->postJson("/api/v1/education/courses/{$course['id']}/enrollments", [
            'student_id_code' => 'STU-3601',
            'student_name' => '=Laila Scholar',
        ])->assertStatus(201)->json('data');

        // Duplicate active enrollment blocked
        $this->withToken($token)->postJson("/api/v1/education/courses/{$course['id']}/enrollments", [
            'student_id_code' => 'stu-3601',
            'student_name' => '=Laila Scholar',
        ])->assertStatus(422)->assertJsonPath('error.code', 'STUDENT_ALREADY_ENROLLED');

        $this->withToken($token)->patchJson("/api/v1/education/enrollments/{$enr['id']}", [
            'status' => 'completed',
            'attendance_percent' => 97.5,
            'grade_letter' => 'A',
        ])->assertOk();

        $csvResp = $this->withToken($token)->get("/api/v1/education/courses/{$course['id']}/roster/export");
        $csvResp->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvResp->headers->get('Content-Type'));
        $csv = $csvResp->streamedContent();
        $this->assertStringContainsString('CS-360', $csv);
        $this->assertStringContainsString('STU-3601', $csv);
        $this->assertStringContainsString("'=Laila Scholar", $csv);
        $this->assertStringContainsString('97.50', $csv);

        $audit = $this->withToken($token)->getJson('/api/v1/audit-logs?event_name=education.roster.exported')->assertOk()->json('data');
        $this->assertNotEmpty($audit['items'] ?? $audit);
    }
}
