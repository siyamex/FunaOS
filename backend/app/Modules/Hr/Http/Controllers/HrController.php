<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Core\Tenancy\Models\Department;
use App\Modules\Hr\Models\Attendance;
use App\Modules\Hr\Models\Employee;
use App\Modules\Hr\Models\JobApplicant;
use App\Modules\Hr\Models\JobPosting;
use App\Modules\Hr\Models\LeaveRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HrController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function overview(): JsonResponse
    {
        $this->ensureEnabled();

        return response()->json([
            'data' => [
                'employees' => Employee::query()->orderBy('full_name')->get(),
                'departments' => Department::query()->orderBy('name')->get(['id', 'code', 'name']),
                'attendances' => Attendance::query()->with('employee:id,full_name,employee_code')->orderByDesc('work_date')->limit(30)->get(),
                'leave_requests' => LeaveRequest::query()->with('employee:id,full_name,employee_code')->orderByDesc('created_at')->get(),
                'job_postings' => JobPosting::query()->with('applicants')->orderByDesc('created_at')->get(),
            ],
        ]);
    }

    public function storeEmployee(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'employee_code' => ['required', 'string', 'max:32'],
            'full_name' => ['required', 'string', 'max:255'],
            'work_email' => ['required', 'email'],
            'job_title' => ['required', 'string', 'max:120'],
            'hire_date' => ['required', 'date'],
            'contract_end_date' => ['nullable', 'date'],
            'department_id' => ['nullable', 'uuid'],
            'manager_id' => ['nullable', 'uuid'],
            'base_salary' => ['required', 'numeric', 'min:0'],
            'employment_type' => ['sometimes', 'in:full_time,part_time,contractor'],
        ]);

        $emp = Employee::query()->create([
            ...$data,
            'employee_code' => strtoupper($data['employee_code']),
            'base_salary' => Decimal::normalize((string) $data['base_salary']),
            'currency_code' => $this->context->company()->currency_code,
            'status' => 'active',
        ]);

        $this->audit->record('hr.employee.created', 'employee', $emp->id, null, ['employee_code' => $emp->employee_code, 'full_name' => $emp->full_name]);

        return response()->json(['data' => $emp->fresh()], 201);
    }

    public function updateEmployee(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $emp = Employee::query()->findOrFail($id);

        $data = $request->validate([
            'full_name' => ['sometimes', 'string', 'max:255'],
            'job_title' => ['sometimes', 'string', 'max:120'],
            'employment_type' => ['sometimes', 'in:full_time,part_time,contractor'],
            'department_id' => ['nullable', 'uuid'],
            'manager_id' => ['nullable', 'uuid'],
            'contract_end_date' => ['nullable', 'date'],
            'base_salary' => ['sometimes', 'numeric', 'min:0'],
            'status' => ['sometimes', 'in:active,on_leave,terminated'],
        ]);

        if (isset($data['base_salary'])) {
            $data['base_salary'] = Decimal::normalize((string) $data['base_salary']);
        }

        $old = $emp->only(array_keys($data));
        $emp->update($data);
        $this->audit->record('hr.employee.updated', 'employee', $emp->id, $old, $data);

        return response()->json(['data' => $emp->fresh()]);
    }

    public function recordAttendance(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'work_date' => ['required', 'date'],
            'worked_hours' => ['required', 'numeric', 'min:0', 'max:24'],
            'overtime_hours' => ['nullable', 'numeric', 'min:0', 'max:16'],
        ]);

        $emp = Employee::query()->findOrFail($data['employee_id']);
        $att = Attendance::query()->create([
            'employee_id' => $emp->id,
            'work_date' => $data['work_date'],
            'check_in_at' => now(),
            'check_out_at' => now(),
            'worked_hours' => $data['worked_hours'],
            'overtime_hours' => $data['overtime_hours'] ?? 0,
            'source' => 'web',
        ]);

        return response()->json(['data' => $att->load('employee:id,full_name,employee_code')], 201);
    }

    public function requestLeave(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'leave_type' => ['required', 'in:annual,sick,unpaid,parental'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'days_requested' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $emp = Employee::query()->findOrFail($data['employee_id']);
        $leave = LeaveRequest::query()->create([
            ...$data,
            'employee_id' => $emp->id,
            'status' => 'pending',
        ]);

        return response()->json(['data' => $leave->load('employee:id,full_name,employee_code')], 201);
    }

    public function approveLeave(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $leave = LeaveRequest::query()->with('employee')->findOrFail($id);
        if ($leave->status !== 'pending') {
            throw new DomainException('Leave request is already processed.', 'INVALID_LEAVE_STATE', 422);
        }

        if ($leave->leave_type === 'annual') {
            $remaining = Decimal::sub((string) $leave->employee->annual_leave_balance_days, (string) $leave->days_requested, 2);
            if (Decimal::comp($remaining, '0', 2) < 0) {
                throw new DomainException('Insufficient annual leave balance.', 'INSUFFICIENT_LEAVE', 422);
            }
            $leave->employee->update(['annual_leave_balance_days' => $remaining]);
        }

        $leave->update([
            'status' => 'approved',
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->audit->record('hr.leave.approved', 'leave_request', $leave->id, null, ['days' => $leave->days_requested]);

        return response()->json(['data' => $leave->fresh()->load('employee:id,full_name,employee_code')]);
    }

    public function rejectLeave(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $leave = LeaveRequest::query()->with('employee')->findOrFail($id);
        if ($leave->status !== 'pending') {
            throw new DomainException('Leave request is already processed.', 'INVALID_LEAVE_STATE', 422);
        }

        $leave->update([
            'status' => 'rejected',
            'reason' => $data['reason'] ?? $leave->reason,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
        ]);

        $this->audit->record('hr.leave.rejected', 'leave_request', $leave->id, null, [
            'days' => $leave->days_requested,
            'reason' => $leave->reason,
        ]);

        return response()->json(['data' => $leave->fresh()->load('employee:id,full_name,employee_code')]);
    }

    public function exportEmployeesCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $employees = Employee::query()->orderBy('employee_code')->get();

        $rows = $employees->map(fn (Employee $emp) => [
            $emp->employee_code,
            $emp->full_name,
            $emp->work_email,
            $emp->job_title,
            $emp->employment_type,
            $emp->hire_date?->toDateString() ?? '',
            Decimal::round((string) $emp->base_salary, 2),
            $emp->currency_code,
            Decimal::round((string) $emp->annual_leave_balance_days, 2),
            $emp->status,
        ])->all();

        $this->audit->record('hr.employees.exported', 'employee', null, null, ['row_count' => count($rows)]);

        return CsvExport::streamDownload(
            'employees-'.now()->format('Y-m-d').'.csv',
            ['Employee Code', 'Full Name', 'Work Email', 'Job Title', 'Employment Type', 'Hire Date', 'Base Salary', 'Currency', 'Leave Balance (Days)', 'Status'],
            $rows,
        );
    }

    public function storeJob(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'employment_type' => ['sometimes', 'in:full_time,part_time,contractor'],
            'description' => ['nullable', 'string'],
        ]);

        $job = JobPosting::query()->create($data);

        return response()->json(['data' => $job], 201);
    }

    public function addApplicant(Request $request, string $jobId): JsonResponse
    {
        $this->ensureEnabled();
        $job = JobPosting::query()->findOrFail($jobId);
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
        ]);

        $applicant = JobApplicant::query()->create([
            'job_posting_id' => $job->id,
            'full_name' => $data['full_name'],
            'email' => $data['email'],
            'stage' => 'applied',
        ]);

        return response()->json(['data' => $applicant], 201);
    }

    public function updateApplicantStage(Request $request, string $applicantId): JsonResponse
    {
        $this->ensureEnabled();
        $applicant = JobApplicant::query()->findOrFail($applicantId);
        $data = $request->validate([
            'stage' => ['required', 'in:applied,screening,interview,offer,rejected'],
        ]);

        $old = $applicant->stage;
        $applicant->update(['stage' => $data['stage']]);
        $this->audit->record('hr.applicant.stage_changed', 'job_applicant', $applicant->id, ['stage' => $old], ['stage' => $applicant->stage]);

        return response()->json(['data' => $applicant->fresh()]);
    }

    public function hireApplicant(Request $request, string $applicantId): JsonResponse
    {
        $this->ensureEnabled();
        $applicant = JobApplicant::query()->with('posting')->findOrFail($applicantId);
        if ($applicant->stage === 'hired') {
            throw new DomainException('Applicant has already been hired and onboarded.', 'APPLICANT_ALREADY_HIRED', 422);
        }

        $data = $request->validate([
            'employee_code' => ['nullable', 'string', 'max:32'],
            'base_salary' => ['nullable', 'numeric', 'min:0'],
            'hire_date' => ['nullable', 'date'],
            'job_title' => ['nullable', 'string', 'max:120'],
        ]);

        $company = $this->context->company();

        $employee = DB::transaction(function () use ($applicant, $data, $company) {
            $seq = Employee::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
            $code = ! empty($data['employee_code'])
                ? strtoupper($data['employee_code'])
                : sprintf('EMP-%s-%04d', now()->format('Y'), $seq);

            $employee = Employee::query()->create([
                'employee_code' => $code,
                'full_name' => $applicant->full_name,
                'work_email' => $applicant->email,
                'job_title' => $data['job_title'] ?? ($applicant->posting?->title ?: 'Team Member'),
                'employment_type' => $applicant->posting?->employment_type ?: 'full_time',
                'hire_date' => $data['hire_date'] ?? now()->toDateString(),
                'base_salary' => Decimal::normalize((string) ($data['base_salary'] ?? '3000')),
                'currency_code' => $company->currency_code,
                'status' => 'active',
            ]);

            $applicant->update(['stage' => 'hired']);

            return $employee;
        });

        $this->audit->record('hr.applicant.hired', 'job_applicant', $applicant->id, null, [
            'employee_id' => $employee->id,
            'employee_code' => $employee->employee_code,
        ]);

        return response()->json([
            'data' => [
                'applicant' => $applicant->fresh(),
                'employee' => $employee,
            ],
        ], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'hr')) {
            throw new DomainException('HR module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
