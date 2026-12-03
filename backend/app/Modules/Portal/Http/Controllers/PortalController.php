<?php

namespace App\Modules\Portal\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Decimal;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Helpdesk\Models\HelpdeskTicket;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\InventoryService;
use App\Modules\Invoicing\Models\Invoice;
use App\Modules\Purchase\Models\PurchaseOrder;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PortalController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
        private readonly InventoryService $inventory,
    ) {}

    public function summary(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $contactId = $request->query('contact_id');
        $contacts = Contact::query()->orderBy('name')->get(['id', 'name', 'email', 'is_customer', 'is_supplier']);

        $selectedId = $contactId ?: $contacts->first()?->id;
        $invoices = $selectedId
            ? Invoice::query()->where('contact_id', $selectedId)->get(['id', 'invoice_number', 'invoice_type', 'status', 'grand_total', 'amount_due'])
            : collect();

        $openAr = '0.000000';
        $openAp = '0.000000';
        foreach ($invoices as $inv) {
            if (! in_array($inv->status, ['posted', 'partial'], true)) {
                continue;
            }
            if ($inv->invoice_type === 'customer_invoice') {
                $openAr = Decimal::add($openAr, (string) $inv->amount_due);
            } elseif ($inv->invoice_type === 'supplier_bill') {
                $openAp = Decimal::add($openAp, (string) $inv->amount_due);
            }
        }

        return response()->json([
            'data' => [
                'partners' => $contacts,
                'selected_contact_id' => $selectedId,
                'balance_summary' => [
                    'open_receivable' => Decimal::round($openAr, 2),
                    'open_payable' => Decimal::round($openAp, 2),
                ],
                'sales_orders' => $selectedId ? SalesOrder::query()->where('contact_id', $selectedId)->get(['id', 'order_number', 'status', 'grand_total', 'order_date']) : [],
                'purchase_orders' => $selectedId ? PurchaseOrder::query()->where('supplier_id', $selectedId)->get(['id', 'po_number', 'status', 'grand_total', 'order_date']) : [],
                'invoices' => $invoices,
                'tickets' => $selectedId ? HelpdeskTicket::query()->where('contact_id', $selectedId)->orderByDesc('created_at')->get(['id', 'ticket_number', 'subject', 'stage', 'priority']) : [],
            ],
        ]);
    }

    public function exportStatementCsv(Request $request): StreamedResponse
    {
        $this->ensureEnabled();
        $contactId = $request->query('contact_id');
        $partner = $contactId
            ? Contact::query()->findOrFail($contactId)
            : Contact::query()->orderBy('name')->first();

        $rows = [];
        $partnerName = $partner?->name ?? 'Unassigned Partner';

        if ($partner) {
            foreach (Invoice::query()->where('contact_id', $partner->id)->orderByDesc('issue_date')->get() as $inv) {
                $rows[] = [
                    $partnerName,
                    strtoupper(str_replace('_', ' ', $inv->invoice_type)),
                    $inv->invoice_number,
                    $inv->status,
                    $inv->issue_date?->toDateString() ?? '',
                    Decimal::round((string) $inv->grand_total, 2),
                    Decimal::round((string) $inv->amount_due, 2),
                ];
            }

            foreach (SalesOrder::query()->where('contact_id', $partner->id)->orderByDesc('order_date')->get() as $so) {
                $rows[] = [
                    $partnerName,
                    'SALES ORDER',
                    $so->order_number,
                    $so->status,
                    (string) ($so->order_date ?? ''),
                    Decimal::round((string) $so->grand_total, 2),
                    '0.00',
                ];
            }

            foreach (PurchaseOrder::query()->where('supplier_id', $partner->id)->orderByDesc('order_date')->get() as $po) {
                $rows[] = [
                    $partnerName,
                    'PURCHASE ORDER',
                    $po->po_number,
                    $po->status,
                    (string) ($po->order_date ?? ''),
                    Decimal::round((string) $po->grand_total, 2),
                    '0.00',
                ];
            }

            foreach (HelpdeskTicket::query()->where('contact_id', $partner->id)->orderByDesc('created_at')->get() as $tkt) {
                $rows[] = [
                    $partnerName,
                    'SUPPORT TICKET',
                    $tkt->ticket_number,
                    $tkt->stage,
                    $tkt->created_at?->toDateString() ?? '',
                    $tkt->priority,
                    $tkt->subject,
                ];
            }
        }

        $this->audit->record('portal.statement.exported', 'contact', $partner?->id ?? $this->context->company()->id, null, [
            'partner_name' => $partnerName,
            'row_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            'partner-portal-statement-'.now()->format('Y-m-d').'.csv',
            ['Partner', 'Category', 'Reference #', 'Status', 'Date', 'Amount / Priority', 'Balance Due / Subject'],
            $rows,
        );
    }

    public function submitTicket(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'contact_id' => ['required', 'uuid'],
            'subject' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'priority' => ['sometimes', 'in:low,medium,high,urgent'],
        ]);

        $contact = Contact::query()->findOrFail($data['contact_id']);
        $company = $this->context->company();
        $seq = HelpdeskTicket::query()->withoutGlobalScopes()->where('company_id', $company->id)->count() + 1;
        $priority = $data['priority'] ?? 'medium';
        $slaHours = match ($priority) {
            'urgent' => 4,
            'high' => 12,
            'medium' => 24,
            default => 48,
        };

        $ticket = HelpdeskTicket::query()->create([
            'ticket_number' => sprintf('TKT-%05d', $seq),
            'contact_id' => $contact->id,
            'assigned_user_id' => $request->user()->id,
            'subject' => $data['subject'],
            'description' => $data['description'],
            'priority' => $priority,
            'stage' => 'new',
            'sla_due_at' => now()->addHours($slaHours),
        ]);

        $this->audit->record('portal.ticket.submitted', 'helpdesk_ticket', $ticket->id, null, [
            'ticket_number' => $ticket->ticket_number,
            'contact_id' => $contact->id,
        ]);

        return response()->json(['data' => $ticket], 201);
    }

    public function acceptOrder(Request $request, string $id): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'accepted_by' => ['required', 'string', 'max:120'],
            'acceptance_note' => ['nullable', 'string', 'max:255'],
        ]);

        $order = SalesOrder::query()->with('lines.product')->findOrFail($id);
        if (! in_array($order->status, ['draft', 'sent', 'approved'], true)) {
            throw new DomainException('Only open quotes can be accepted.', 'INVALID_ORDER_STATE', 422);
        }

        $warehouse = $order->warehouse_id
            ? Warehouse::query()->findOrFail($order->warehouse_id)
            : $this->inventory->ensureDefaultWarehouse($this->context->company());

        DB::transaction(function () use ($order, $warehouse, $data, $request) {
            foreach ($order->lines as $line) {
                if ($line->product) {
                    $this->inventory->reserve($line->product, $warehouse, $line->quantity);
                }
            }
            $noteLine = 'Portal acceptance by '.$data['accepted_by'].(! empty($data['acceptance_note']) ? " ({$data['acceptance_note']})" : '');
            $order->update([
                'status' => 'confirmed',
                'approved_by' => $request->user()->id,
                'confirmed_at' => now(),
                'notes' => trim(($order->notes ? $order->notes."\n" : '').$noteLine),
            ]);
        });

        return response()->json(['data' => $order->fresh()]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'portal')) {
            throw new DomainException('Partner Portal module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
