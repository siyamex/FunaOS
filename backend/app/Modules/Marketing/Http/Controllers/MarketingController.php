<?php

namespace App\Modules\Marketing\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Contacts\Models\Contact;
use App\Modules\Marketing\Models\MarketingCampaign;
use App\Modules\Marketing\Models\MarketingList;
use App\Modules\Marketing\Models\MarketingSubscriber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarketingController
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
                'lists' => MarketingList::query()->with('subscribers')->orderBy('name')->get(),
                'campaigns' => MarketingCampaign::query()->with('list:id,name')->orderByDesc('created_at')->get(),
            ],
        ]);
    }

    public function storeList(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        return response()->json(['data' => MarketingList::query()->create($data)->load('subscribers')], 201);
    }

    public function addSubscriber(Request $request, string $listId): JsonResponse
    {
        $this->ensureEnabled();
        $list = MarketingList::query()->findOrFail($listId);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'full_name' => ['nullable', 'string', 'max:255'],
            'consented' => ['boolean'],
        ]);

        $sub = MarketingSubscriber::query()->updateOrCreate(
            ['list_id' => $list->id, 'email' => mb_strtolower($data['email'])],
            [
                'full_name' => $data['full_name'] ?? null,
                'consented' => $data['consented'] ?? true,
                'unsubscribed_at' => ($data['consented'] ?? true) ? null : now(),
            ],
        );

        return response()->json(['data' => $sub], 201);
    }

    public function importContacts(Request $request, string $listId): JsonResponse
    {
        $this->ensureEnabled();
        $list = MarketingList::query()->findOrFail($listId);
        $data = $request->validate([
            'segment' => ['nullable', 'in:all,customers,suppliers'],
        ]);

        $query = Contact::query()->whereNotNull('email')->where('email', '!=', '');
        if (($data['segment'] ?? 'all') === 'customers') {
            $query->where('is_customer', true);
        } elseif (($data['segment'] ?? 'all') === 'suppliers') {
            $query->where('is_supplier', true);
        }

        $imported = 0;
        foreach ($query->get(['name', 'email']) as $contact) {
            MarketingSubscriber::query()->updateOrCreate(
                ['list_id' => $list->id, 'email' => mb_strtolower((string) $contact->email)],
                ['full_name' => $contact->name, 'consented' => true, 'unsubscribed_at' => null],
            );
            $imported++;
        }

        return response()->json(['data' => ['imported_count' => $imported, 'list' => $list->fresh()->load('subscribers')]]);
    }

    public function unsubscribe(string $subscriberId): JsonResponse
    {
        $this->ensureEnabled();
        $sub = MarketingSubscriber::query()->findOrFail($subscriberId);
        $sub->update(['consented' => false, 'unsubscribed_at' => now()]);

        $this->audit->record('marketing.subscriber.unsubscribed', 'marketing_subscriber', $sub->id, null, [
            'email' => $sub->email,
            'list_id' => $sub->list_id,
        ]);

        return response()->json(['data' => $sub->fresh()]);
    }

    public function exportListCsv(Request $request, string $listId): StreamedResponse
    {
        $this->ensureEnabled();
        $list = MarketingList::query()->findOrFail($listId);
        $consentedOnly = $request->boolean('consented_only', false);

        $query = MarketingSubscriber::query()->where('list_id', $list->id)->orderBy('email');
        if ($consentedOnly) {
            $query->where('consented', true);
        }

        $subs = $query->get();
        $rows = $subs->map(fn (MarketingSubscriber $s) => [
            $s->email,
            $s->full_name ?? '',
            $s->consented ? 'opted_in' : 'unsubscribed',
            $s->unsubscribed_at?->toIso8601String() ?? '',
            $s->created_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record('marketing.list.exported', 'marketing_list', $list->id, null, [
            'row_count' => count($rows),
            'consented_only' => $consentedOnly,
        ]);

        return CsvExport::streamDownload(
            'marketing-list-'.now()->format('Y-m-d').'.csv',
            ['Email', 'Full Name', 'Consent Status', 'Unsubscribed At', 'Subscribed At'],
            $rows,
        );
    }

    public function storeAndSendCampaign(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'list_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:255'],
            'channel' => ['required', 'in:email,sms,social'],
            'utm_source' => ['nullable', 'string', 'max:64'],
            'utm_campaign' => ['nullable', 'string', 'max:120'],
            'scheduled_at' => ['nullable', 'date'],
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $list = MarketingList::query()->findOrFail($data['list_id']);
        $consentedCount = MarketingSubscriber::query()
            ->where('list_id', $list->id)
            ->where('consented', true)
            ->count();

        $scheduledAt = ! empty($data['scheduled_at']) ? Carbon::parse($data['scheduled_at']) : null;
        $isFuture = $scheduledAt !== null && $scheduledAt->isFuture();

        $campaign = MarketingCampaign::query()->create([
            ...$data,
            'status' => $isFuture ? 'scheduled' : 'sent',
            'recipients_count' => $consentedCount,
            'scheduled_at' => $scheduledAt,
            'sent_at' => $isFuture ? null : now(),
        ]);

        $this->audit->record(
            $isFuture ? 'marketing.campaign.scheduled' : 'marketing.campaign.sent',
            'marketing_campaign',
            $campaign->id,
            null,
            ['recipients' => $consentedCount],
        );

        return response()->json(['data' => $campaign->load('list')], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'marketing')) {
            throw new DomainException('Marketing module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
