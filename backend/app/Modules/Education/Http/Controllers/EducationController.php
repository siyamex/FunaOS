<?php

namespace App\Modules\Education\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Education\Models\EducationCourse;
use App\Modules\Education\Models\EducationEnrollment;
use App\Modules\Invoicing\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EducationController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
        private readonly InvoiceService $invoices,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => [
                'courses' => EducationCourse::query()->with('enrollments')->orderBy('course_code')->get(),
            ],
        ]);
    }

    public function storeCourse(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'course_code' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:255'],
            'department_name' => ['nullable', 'string', 'max:120'],
            'term_code' => ['nullable', 'string', 'max:32'],
            'credits' => ['required', 'integer', 'min:1', 'max:30'],
            'tuition_fee' => ['required', 'numeric', 'min:0'],
            'instructor_name' => ['required', 'string', 'max:255'],
        ]);

        $course = EducationCourse::query()->create([
            ...$data,
            'course_code' => strtoupper(trim($data['course_code'])),
            'tuition_fee' => Decimal::normalize((string) $data['tuition_fee']),
            'status' => 'active',
        ]);

        return response()->json(['data' => $course->load('enrollments')], 201);
    }

    public function enrollStudent(Request $request, string $courseId): JsonResponse
    {
        $this->ensureEnabled();
        $course = EducationCourse::query()->findOrFail($courseId);
        $data = $request->validate([
            'student_id_code' => ['required', 'string', 'max:40'],
            'student_name' => ['required', 'string', 'max:255'],
        ]);

        $studentCode = strtoupper(trim($data['student_id_code']));
        $duplicate = EducationEnrollment::query()
            ->where('course_id', $course->id)
            ->where('student_id_code', $studentCode)
            ->where('status', '!=', 'withdrawn')
            ->exists();

        if ($duplicate) {
            throw new DomainException(
                "Student [{$studentCode}] is already actively enrolled in {$course->course_code}.",
                'STUDENT_ALREADY_ENROLLED',
                422,
            );
        }

        $enrollment = EducationEnrollment::query()->create([
            'course_id' => $course->id,
            'student_id_code' => $studentCode,
            'student_name' => $data['student_name'],
            'status' => 'enrolled',
            'attendance_percent' => 100.00,
        ]);

        $this->audit->record('education.enrollment.created', 'education_enrollment', $enrollment->id, null, [
            'course_code' => $course->course_code,
            'student_id_code' => $studentCode,
        ]);

        return response()->json(['data' => $enrollment], 201);
    }

    public function updateEnrollment(Request $request, string $enrollmentId): JsonResponse
    {
        $this->ensureEnabled();
        $enrollment = EducationEnrollment::query()->findOrFail($enrollmentId);
        $data = $request->validate([
            'status' => ['sometimes', 'in:enrolled,completed,withdrawn'],
            'attendance_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'grade_letter' => ['nullable', 'string', 'max:16'],
        ]);

        $enrollment->update($data);

        $this->audit->record('education.enrollment.updated', 'education_enrollment', $enrollment->id, null, [
            'status' => $enrollment->status,
            'grade_letter' => $enrollment->grade_letter,
        ]);

        return response()->json(['data' => $enrollment->fresh()]);
    }

    public function billEnrollment(Request $request, string $enrollmentId): JsonResponse
    {
        $this->ensureEnabled();
        $enrollment = EducationEnrollment::query()->with('course')->findOrFail($enrollmentId);
        if ($enrollment->invoice_id) {
            throw new DomainException('Tuition invoice already generated for this enrollment.', 'TUITION_ALREADY_BILLED', 422);
        }

        $course = $enrollment->course;
        if (! $course || Decimal::comp((string) $course->tuition_fee, '0') <= 0) {
            throw new DomainException('Course tuition fee must be positive to generate an invoice.', 'ZERO_TUITION', 422);
        }

        $company = $this->context->company();
        $contact = Contact::query()->firstOrCreate(
            ['company_id' => $company->id, 'email' => strtolower($enrollment->student_id_code).'@students.local'],
            [
                'tenant_id' => $company->tenant_id,
                'type' => 'individual',
                'is_customer' => true,
                'name' => $enrollment->student_name,
                'currency_code' => $company->currency_code,
            ],
        );

        $invoice = $this->invoices->createInvoice(
            company: $company,
            contact: $contact,
            invoiceType: 'customer_invoice',
            lines: [[
                'description' => "Tuition Fee: {$course->course_code} — {$course->title}",
                'quantity' => '1',
                'unit_price' => (string) $course->tuition_fee,
                'tax_rate_percent' => '0',
            ]],
            notes: "Student ID: {$enrollment->student_id_code}".($course->term_code ? " | Term: {$course->term_code}" : ''),
            actor: $request->user(),
            postImmediately: false,
        );

        $enrollment->update(['invoice_id' => $invoice->id]);

        return response()->json(['data' => ['enrollment' => $enrollment->fresh(), 'invoice' => $invoice]], 201);
    }

    public function exportRosterCsv(string $courseId): StreamedResponse
    {
        $this->ensureEnabled();
        $course = EducationCourse::query()->with('enrollments')->findOrFail($courseId);

        $rows = $course->enrollments->sortBy('student_id_code')->map(fn (EducationEnrollment $e) => [
            $course->course_code,
            $course->title,
            $e->student_id_code,
            $e->student_name,
            $e->status,
            Decimal::round((string) $e->attendance_percent, 2),
            $e->grade_letter ?? '',
        ])->values()->all();

        $this->audit->record('education.roster.exported', 'education_course', $course->id, null, [
            'course_code' => $course->course_code,
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            strtolower($course->course_code).'-roster-'.now()->format('Y-m-d').'.csv',
            ['Course Code', 'Course Title', 'Student ID', 'Student Name', 'Status', 'Attendance %', 'Grade'],
            $rows,
        );
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'education')) {
            throw new DomainException('Education & LMS module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
