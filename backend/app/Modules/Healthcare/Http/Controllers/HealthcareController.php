<?php

namespace App\Modules\Healthcare\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Healthcare\Models\HealthcareEncounter;
use App\Modules\Healthcare\Models\HealthcarePatient;
use App\Modules\Invoicing\Services\InvoiceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HealthcareController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
        private readonly InvoiceService $invoices,
    ) {}

    public function overview(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $q = trim((string) $request->query('q', ''));

        $patientQuery = HealthcarePatient::query()->with('encounters')->orderBy('full_name');
        $encounterQuery = HealthcareEncounter::query()->with('patient:id,mrn,full_name')->orderByDesc('created_at');

        if ($q !== '') {
            $term = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q).'%';
            $patientQuery->where(function ($sub) use ($term) {
                $sub->where('mrn', 'like', $term)->orWhere('full_name', 'like', $term);
            });
            $encounterQuery->where(function ($outer) use ($term) {
                $outer->whereHas('patient', function ($sub) use ($term) {
                    $sub->where('mrn', 'like', $term)->orWhere('full_name', 'like', $term);
                })->orWhere('chief_complaint', 'like', $term);
            });
        }

        return response()->json([
            'data' => [
                'patients' => $patientQuery->get(),
                'encounters' => $encounterQuery->limit(50)->get(),
            ],
        ]);
    }

    public function storePatient(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'mrn' => ['required', 'string', 'max:40'],
            'full_name' => ['required', 'string', 'max:255'],
            'date_of_birth' => ['nullable', 'date'],
            'gender' => ['nullable', 'string', 'max:32'],
            'phone' => ['nullable', 'string', 'max:64'],
            'blood_group' => ['nullable', 'string', 'max:16'],
            'allergies' => ['nullable', 'array'],
        ]);

        $patient = HealthcarePatient::query()->create([
            ...$data,
            'mrn' => strtoupper(trim($data['mrn'])),
        ]);

        $this->audit->record('healthcare.patient.registered', 'healthcare_patient', $patient->id, null, ['mrn' => $patient->mrn]);

        return response()->json(['data' => $patient->load('encounters')], 201);
    }

    public function storeEncounter(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'patient_id' => ['required', 'uuid'],
            'clinician_name' => ['required', 'string', 'max:255'],
            'encounter_type' => ['required', 'in:outpatient,inpatient,triage,lab'],
            'scheduled_at' => ['nullable', 'date'],
            'chief_complaint' => ['required', 'string', 'max:255'],
            'clinical_notes' => ['nullable', 'string'],
            'diagnosis_code' => ['nullable', 'string', 'max:64'],
            'vitals' => ['nullable', 'array'],
            'soap_notes' => ['nullable', 'array'],
            'prescriptions' => ['nullable', 'array'],
        ]);

        $patient = HealthcarePatient::query()->findOrFail($data['patient_id']);
        $encounter = HealthcareEncounter::query()->create([
            ...$data,
            'patient_id' => $patient->id,
            'status' => 'scheduled',
            'scheduled_at' => $data['scheduled_at'] ?? now(),
        ]);

        return response()->json(['data' => $encounter->load('patient:id,mrn,full_name')], 201);
    }

    public function updateEncounter(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $encounter = HealthcareEncounter::query()->findOrFail($id);
        $data = $request->validate([
            'status' => ['sometimes', 'in:scheduled,in_progress,completed,cancelled'],
            'clinical_notes' => ['nullable', 'string'],
            'diagnosis_code' => ['nullable', 'string', 'max:64'],
            'vitals' => ['nullable', 'array'],
            'soap_notes' => ['nullable', 'array'],
            'prescriptions' => ['nullable', 'array'],
        ]);

        $previousStatus = $encounter->status;
        $encounter->update($data);

        $this->audit->record('healthcare.encounter.updated', 'healthcare_encounter', $encounter->id, ['status' => $previousStatus], [
            'status' => $encounter->status,
            'diagnosis_code' => $encounter->diagnosis_code,
        ]);

        return response()->json(['data' => $encounter->fresh()->load('patient:id,mrn,full_name')]);
    }

    public function billEncounter(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $encounter = HealthcareEncounter::query()->with('patient')->findOrFail($id);
        if ($encounter->invoice_id) {
            throw new DomainException('Encounter has already been billed to an invoice.', 'ENCOUNTER_ALREADY_BILLED', 422);
        }

        $data = $request->validate([
            'fee' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $company = $this->context->company();
        $patientName = $encounter->patient?->full_name ?? 'Clinic Patient';
        $mrn = $encounter->patient?->mrn ?? $encounter->id;
        $contact = Contact::query()->firstOrCreate(
            ['company_id' => $company->id, 'email' => strtolower($mrn).'@patients.local'],
            [
                'tenant_id' => $company->tenant_id,
                'type' => 'individual',
                'is_customer' => true,
                'name' => $patientName,
                'phone' => $encounter->patient?->phone,
                'currency_code' => $company->currency_code,
            ],
        );

        $invoice = $this->invoices->createInvoice(
            company: $company,
            contact: $contact,
            invoiceType: 'customer_invoice',
            lines: [[
                'description' => $data['description'] ?? "Clinical Consultation ({$encounter->encounter_type}) — {$encounter->chief_complaint}",
                'quantity' => '1',
                'unit_price' => (string) $data['fee'],
                'tax_rate_percent' => '0',
            ]],
            notes: "Patient MRN: {$mrn}, Diagnosis: ".($encounter->diagnosis_code ?? 'Pending'),
            actor: $request->user(),
            postImmediately: false,
        );

        $encounter->update(['invoice_id' => $invoice->id]);

        return response()->json(['data' => ['encounter' => $encounter->fresh()->load('patient:id,mrn,full_name'), 'invoice' => $invoice]], 201);
    }

    public function exportEncountersCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'status' => ['nullable', 'in:scheduled,in_progress,completed,cancelled'],
        ]);

        $query = HealthcareEncounter::query()->with('patient:id,mrn,full_name')->orderByDesc('scheduled_at');
        if (! empty($data['status'])) {
            $query->where('status', $data['status']);
        }

        $encounters = $query->limit(2000)->get();
        $rows = $encounters->map(fn (HealthcareEncounter $enc) => [
            $enc->scheduled_at?->toIso8601String() ?? '',
            $enc->patient?->mrn ?? '',
            $enc->patient?->full_name ?? '',
            $enc->encounter_type,
            $enc->clinician_name,
            $enc->status,
            $enc->diagnosis_code ?? '',
            $enc->chief_complaint,
        ])->all();

        $this->audit->record('healthcare.encounters.exported', 'healthcare_encounter', null, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'healthcare-encounters-'.now()->format('Y-m-d').'.csv',
            ['Scheduled At', 'MRN', 'Patient Name', 'Type', 'Clinician', 'Status', 'Diagnosis Code', 'Chief Complaint'],
            $rows,
        );
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'healthcare')) {
            throw new DomainException('Healthcare EMR module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
