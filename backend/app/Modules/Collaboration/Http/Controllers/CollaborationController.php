<?php

namespace App\Modules\Collaboration\Http\Controllers;

use App\Core\ModuleEngine\Services\ModuleRegistry;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\CompanyContext;
use App\Modules\Collaboration\Models\ChannelMessage;
use App\Modules\Collaboration\Models\RecordComment;
use App\Modules\Collaboration\Models\TeamChannel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CollaborationController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ModuleRegistry $modules,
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

        return response()->json(['data' => $channel->load('messages.author:id,name,email')], 201);
    }

    public function postChannelMessage(Request $request, string $channelId): JsonResponse
    {
        $this->ensureEnabled();
        $channel = TeamChannel::query()->findOrFail($channelId);
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);

        $msg = ChannelMessage::query()->create([
            'channel_id' => $channel->id,
            'user_id' => $request->user()->id,
            'body' => $data['body'],
        ]);

        return response()->json(['data' => $msg->load('author:id,name,email')], 201);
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
