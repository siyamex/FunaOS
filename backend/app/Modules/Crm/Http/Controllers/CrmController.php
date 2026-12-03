<?php

namespace App\Modules\Crm\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\DomainEventDispatcher;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Crm\Models\CrmActivity;
use App\Modules\Crm\Models\CrmLead;
use App\Modules\Crm\Models\CrmPipeline;
use App\Modules\Crm\Models\CrmStage;
use App\Modules\Products\Models\Product;
use App\Modules\Sales\Services\SalesOrderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CrmController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
        private readonly SalesOrderService $salesOrders,
        private readonly DomainEventDispatcher $events,
    ) {}

    public function board(): JsonResponse
    {
        $this->ensureEnabled();
        $pipeline = $this->ensureDefaultPipeline();

        $leads = CrmLead::query()
            ->with(['contact:id,name,email', 'activities', 'stage:id,name,probability,is_won,is_lost'])
            ->where('pipeline_id', $pipeline->id)
            ->orderByDesc('updated_at')
            ->get();

        $openValue = '0.000000';
        $weightedForecast = '0.000000';
        $wonValue = '0.000000';
        $openCount = 0;
        $wonCount = 0;
        $lostCount = 0;

        foreach ($leads as $lead) {
            $rev = (string) $lead->expected_revenue;
            $prob = (string) ($lead->probability ?? $lead->stage?->probability ?? 0);
            if ($lead->status === 'won') {
                $wonValue = Decimal::add($wonValue, $rev);
                $wonCount++;
            } elseif ($lead->status === 'lost') {
                $lostCount++;
            } else {
                $openValue = Decimal::add($openValue, $rev);
                $weightedForecast = Decimal::add(
                    $weightedForecast,
                    Decimal::div(Decimal::mul($rev, $prob), '100'),
                );
                $openCount++;
            }
        }

        return response()->json([
            'data' => [
                'pipeline' => $pipeline->load('stages'),
                'leads' => $leads,
                'forecast' => [
                    'open_value' => Decimal::round($openValue, 2),
                    'weighted_forecast' => Decimal::round($weightedForecast, 2),
                    'won_value' => Decimal::round($wonValue, 2),
                    'open_count' => $openCount,
                    'won_count' => $wonCount,
                    'lost_count' => $lostCount,
                ],
            ],
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $this->ensureEnabled();
        $pipeline = $this->ensureDefaultPipeline();

        $leads = CrmLead::query()
            ->with(['contact:id,name,email', 'stage:id,name,probability'])
            ->where('pipeline_id', $pipeline->id)
            ->orderByDesc('updated_at')
            ->get();

        $rows = $leads->map(function (CrmLead $lead) {
            $rev = (string) $lead->expected_revenue;
            $prob = (string) ($lead->probability ?? $lead->stage?->probability ?? 0);
            $weighted = $lead->status === 'won'
                ? $rev
                : ($lead->status === 'lost' ? '0.00' : Decimal::div(Decimal::mul($rev, $prob), '100'));

            return [
                $lead->title,
                $lead->type,
                $lead->contact?->name ?? $lead->contact_name ?? '',
                $lead->contact?->email ?? $lead->email ?? '',
                $lead->stage?->name ?? '',
                $lead->status,
                Decimal::round($rev, 2),
                $prob,
                Decimal::round($weighted, 2),
                (string) $lead->score,
                $lead->lost_reason ?? '',
            ];
        })->all();

        $this->audit->record('crm.leads.exported', 'crm_pipeline', $pipeline->id, null, [
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'crm-pipeline-'.now()->format('Y-m-d').'.csv',
            ['Title', 'Type', 'Contact', 'Email', 'Stage', 'Status', 'Expected Revenue', 'Probability %', 'Weighted Forecast', 'Score', 'Lost Reason'],
            $rows,
        );
    }

    public function storeLead(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $pipeline = $this->ensureDefaultPipeline();
        $firstStage = $pipeline->stages()->firstOrFail();

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'type' => ['sometimes', 'in:lead,opportunity'],
            'contact_id' => ['nullable', 'uuid'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:64'],
            'expected_revenue' => ['nullable', 'numeric', 'min:0'],
            'score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'stage_id' => ['nullable', 'uuid'],
            'notes' => ['nullable', 'string'],
        ]);

        $stage = ! empty($data['stage_id'])
            ? CrmStage::query()->where('pipeline_id', $pipeline->id)->findOrFail($data['stage_id'])
            : $firstStage;

        $lead = CrmLead::query()->create([
            'pipeline_id' => $pipeline->id,
            'stage_id' => $stage->id,
            'contact_id' => $data['contact_id'] ?? null,
            'assigned_user_id' => $request->user()->id,
            'type' => $data['type'] ?? 'opportunity',
            'title' => $data['title'],
            'contact_name' => $data['contact_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'expected_revenue' => Decimal::normalize((string) ($data['expected_revenue'] ?? '0')),
            'probability' => $stage->probability,
            'score' => $data['score'] ?? 60,
            'status' => $stage->is_won ? 'won' : ($stage->is_lost ? 'lost' : 'open'),
            'notes' => $data['notes'] ?? null,
        ]);

        $this->audit->record('crm.lead.created', 'crm_lead', $lead->id, null, ['title' => $lead->title]);

        $this->events->dispatch('crm.lead.created', [
            'id' => $lead->id,
            'title' => $lead->title,
            'expected_revenue' => (string) $lead->expected_revenue,
            'status' => $lead->status,
        ], $this->context->company(), $request->user());

        return response()->json(['data' => $lead->load('stage', 'contact')], 201);
    }

    public function moveStage(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $lead = CrmLead::query()->findOrFail($id);
        $data = $request->validate([
            'stage_id' => ['required', 'uuid'],
            'lost_reason' => ['nullable', 'string', 'max:255'],
        ]);

        $stage = CrmStage::query()->where('pipeline_id', $lead->pipeline_id)->findOrFail($data['stage_id']);
        $oldStageId = $lead->stage_id;

        $lead->update([
            'stage_id' => $stage->id,
            'probability' => $stage->probability,
            'status' => $stage->is_won ? 'won' : ($stage->is_lost ? 'lost' : 'open'),
            'lost_reason' => $stage->is_lost ? ($data['lost_reason'] ?? $lead->lost_reason) : null,
        ]);

        $this->audit->record('crm.lead.stage_changed', 'crm_lead', $lead->id, ['stage_id' => $oldStageId], ['stage_id' => $stage->id, 'status' => $lead->status]);

        return response()->json(['data' => $lead->fresh()->load('stage', 'contact')]);
    }

    public function addActivity(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $lead = CrmLead::query()->findOrFail($id);
        $data = $request->validate([
            'activity_type' => ['required', 'in:call,meeting,email,note'],
            'summary' => ['required', 'string', 'max:500'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $scheduledAt = $data['scheduled_at'] ?? null;
        $act = CrmActivity::query()->create([
            'lead_id' => $lead->id,
            'user_id' => $request->user()->id,
            'activity_type' => $data['activity_type'],
            'summary' => $data['summary'],
            'scheduled_at' => $scheduledAt,
            'completed_at' => $scheduledAt ? null : now(),
        ]);

        return response()->json(['data' => $act], 201);
    }

    public function convertToQuotation(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $lead = CrmLead::query()->findOrFail($id);
        $data = $request->validate([
            'contact_id' => ['nullable', 'uuid'],
            'product_id' => ['nullable', 'uuid'],
            'lines' => ['nullable', 'array', 'min:1'],
            'lines.*.product_id' => ['required_with:lines', 'uuid'],
            'lines.*.quantity' => ['required_with:lines', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        $company = $this->context->company();

        if (! empty($data['contact_id'])) {
            $contact = Contact::query()->findOrFail($data['contact_id']);
        } elseif ($lead->contact_id) {
            $contact = Contact::query()->findOrFail($lead->contact_id);
        } else {
            $contact = Contact::query()->firstOrCreate(
                ['email' => $lead->email ?: ('lead-'.substr($lead->id, 0, 8).'@crm.local')],
                [
                    'type' => 'company',
                    'is_customer' => true,
                    'is_supplier' => false,
                    'name' => $lead->contact_name ?: $lead->title,
                    'phone' => $lead->phone,
                    'currency_code' => $company->currency_code,
                ],
            );
            $lead->update(['contact_id' => $contact->id]);
        }

        if (! empty($data['lines'])) {
            $lines = $data['lines'];
        } else {
            $product = ! empty($data['product_id'])
                ? Product::query()->findOrFail($data['product_id'])
                : Product::query()->firstOrCreate(
                    ['sku' => 'SRV-CRM-DEAL'],
                    [
                        'name' => 'CRM Commercial Deal Package',
                        'product_type' => 'service',
                        'uom' => 'unit',
                        'sale_price' => Decimal::comp((string) $lead->expected_revenue, '0') > 0 ? $lead->expected_revenue : '1000.000000',
                        'cost_price' => '0.000000',
                        'tax_rate_percent' => '0.0000',
                        'is_active' => true,
                    ],
                );

            $unitPrice = Decimal::comp((string) $lead->expected_revenue, '0') > 0
                ? $lead->expected_revenue
                : $product->sale_price;

            $lines = [
                [
                    'product_id' => $product->id,
                    'quantity' => '1',
                    'unit_price' => $unitPrice,
                ],
            ];
        }

        $order = $this->salesOrders->createQuotation(
            company: $company,
            contact: $contact,
            rawLines: $lines,
            actor: $request->user(),
            opportunityId: $lead->id,
            notes: "Converted from CRM Opportunity: {$lead->title}",
        );

        CrmActivity::query()->create([
            'lead_id' => $lead->id,
            'user_id' => $request->user()->id,
            'activity_type' => 'note',
            'summary' => "Converted opportunity to quotation {$order->order_number}",
            'completed_at' => now(),
        ]);

        $this->audit->record('crm.lead.converted_to_quote', 'crm_lead', $lead->id, null, [
            'sales_order_id' => $order->id,
            'order_number' => $order->order_number,
        ]);

        return response()->json(['data' => $order], 201);
    }

    private function ensureDefaultPipeline(): CrmPipeline
    {
        $pipeline = CrmPipeline::query()->orderByDesc('is_default')->first();
        if ($pipeline) {
            return $pipeline;
        }

        $pipeline = CrmPipeline::query()->create([
            'name' => 'Standard B2B Pipeline',
            'is_default' => true,
        ]);

        $stages = [
            ['name' => 'New Lead', 'sequence' => 10, 'probability' => 15, 'is_won' => false, 'is_lost' => false],
            ['name' => 'Qualified', 'sequence' => 20, 'probability' => 40, 'is_won' => false, 'is_lost' => false],
            ['name' => 'Proposal Sent', 'sequence' => 30, 'probability' => 70, 'is_won' => false, 'is_lost' => false],
            ['name' => 'Won', 'sequence' => 40, 'probability' => 100, 'is_won' => true, 'is_lost' => false],
            ['name' => 'Lost', 'sequence' => 50, 'probability' => 0, 'is_won' => false, 'is_lost' => true],
        ];
        foreach ($stages as $s) {
            CrmStage::query()->create(['pipeline_id' => $pipeline->id, ...$s]);
        }

        return $pipeline;
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'crm')) {
            throw new DomainException('CRM module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
