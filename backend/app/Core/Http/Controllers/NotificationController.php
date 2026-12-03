<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Notifications\Models\Notification;
use App\Core\Shared\CsvExport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class NotificationController
{
    public function __construct(private readonly AuditLogService $audit) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $notifications = Notification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(30)
            ->get();

        return response()->json(['data' => $notifications]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $notifications = Notification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(200)
            ->get();

        $rows = $notifications->map(fn (Notification $n) => [
            $n->id,
            $n->title,
            $n->body ?? '',
            $n->type ?? 'system',
            $n->severity ?? 'info',
            $n->read_at ? 'Read' : 'Unread',
            $n->action_url ?? '',
            $n->created_at?->toIso8601String() ?? '',
        ])->all();

        $this->audit->record(
            event: 'notifications.exported',
            auditableType: 'notification',
            auditableId: $user->id,
            newValues: ['row_count' => count($rows)],
            actor: $user,
            request: $request,
        );

        return CsvExport::streamDownload(
            'notifications-'.now()->format('Y-m-d').'.csv',
            ['ID', 'Title', 'Message', 'Type', 'Severity', 'Status', 'Action URL', 'Created At'],
            $rows,
        );
    }

    public function markRead(Request $request, string $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $notification = Notification::query()
            ->where('user_id', $user->id)
            ->findOrFail($id);

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['data' => $notification]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        Notification::query()
            ->where('user_id', $user->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['data' => ['marked_all_read' => true]]);
    }
}
