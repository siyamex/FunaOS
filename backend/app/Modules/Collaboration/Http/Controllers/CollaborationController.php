<?php

namespace App\Modules\Collaboration\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\CsvExport;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Collaboration\Models\ChannelMessage;
use App\Modules\Collaboration\Models\RecordComment;
use App\Modules\Collaboration\Models\TeamChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CollaborationController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
        private readonly AuditLogService $audit,
    ) {}

    public function channels(): JsonResponse
    {
        $this->ensureEnabled();

        $channels = TeamChannel::query()->with('messages.author:id,name,email')->orderBy('name')->get();
        if ($channels->isEmpty()) {
            TeamChannel::query()->create(['name' => 'general', 'description' => 'Company-wide announcements & discussions']);
            $channels = TeamChannel::query()->with('messages.author:id,name,email')->orderBy('name')->get();
        }

        return response()->json(['data' => $channels]);
    }

    public function storeChannel(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $channel = TeamChannel::query()->create([
            'name' => strtolower(str_replace(' ', '-', trim($data['name']))),
            'description' => $data['description'] ?? null,
        ]);

        $this->audit->record('collaboration.channel.created', 'team_channel', $channel->id, null, [
            'name' => $channel->name,
        ]);

        return response()->json(['data' => $channel->load('messages.author:id,name,email')], 201);
    }

    public function postChannelMessage(Request $request, string $channelId): JsonResponse
    {
        $this->ensureEnabled();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_message_id' => ['nullable', 'uuid'],
        ]);

        $msg = ChannelMessage::query()->create([
            'channel_id' => $channel->id,
            'user_id' => $request->user()->id,
            'parent_message_id' => $data['parent_message_id'] ?? null,
            'body' => $data['body'],
        ]);

        $this->audit->record('collaboration.message.posted', 'channel_message', $msg->id, null, [
            'channel_id' => $channel->id,
            'channel_name' => $channel->name,
        ]);

        return response()->json(['data' => $msg->load('author:id,name,email')], 201);
    }

    public function exportChannelCsv(string $channelId): StreamedResponse
    {
        $this->ensureEnabled();
        $channel = TeamChannel::query()->with(['messages.author:id,name,email'])->findOrFail($channelId);

        $rows = $channel->messages->sortBy('created_at')->map(fn (ChannelMessage $m) => [
            $m->id,
            '#'.$channel->name,
            $m->author?->name ?? 'User',
            $m->author?->email ?? '',
            $m->body,
            $m->created_at?->toIso8601String() ?? '',
        ])->values()->all();

        $this->audit->record('collaboration.channel.exported', 'team_channel', $channel->id, null, [
            'channel_name' => $channel->name,
            'message_count' => count($rows),
        ]);

        return CsvExport::streamDownload(
            "channel-{$channel->name}-".now()->format('Y-m-d').'.csv',
            ['Message ID', 'Channel', 'Author', 'Author Email', 'Message', 'Posted At'],
            $rows,
        );
    }

    public function recordComments(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:64'],
            'entity_id' => ['required', 'string', 'max:64'],
        ]);

        return response()->json([
            'data' => RecordComment::query()
                ->with('author:id,name,email')
                ->where('entity_type', $data['entity_type'])
                ->where('entity_id', $data['entity_id'])
                ->orderBy('created_at')
                ->get(),
        ]);
    }

    public function storeRecordComment(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:64'],
            'entity_id' => ['required', 'string', 'max:64'],
            'body' => ['required', 'string', 'max:2000'],
            'is_internal' => ['boolean'],
        ]);

        $comment = RecordComment::query()->create([
            ...$data,
            'user_id' => $request->user()->id,
            'is_internal' => $data['is_internal'] ?? true,
        ]);

        return response()->json(['data' => $comment->load('author:id,name,email')], 201);
    }

    private function ensureEnabled(): void
    {
        if (! $this->modules->isEnabledForTenant($this->context->tenantId(), 'collaboration')) {
            throw new DomainException('Collaboration module is not enabled.', 'MODULE_DISABLED', 403);
        }
    }
}
