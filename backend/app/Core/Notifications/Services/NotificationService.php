<?php

namespace App\Core\Notifications\Services;

use App\Core\Notifications\Events\NotificationDispatchedEvent;
use App\Core\Notifications\Models\Notification;
use App\Models\User;

final class NotificationService
{
    public function send(
        User $recipient,
        string $title,
        string $body = '',
        string $type = 'system',
        string $severity = 'info',
        ?string $actionUrl = null,
        ?string $companyId = null,
        array $data = [],
    ): Notification {
        $notification = Notification::query()->create([
            'tenant_id' => $recipient->tenant_id,
            'company_id' => $companyId ?? $recipient->default_company_id,
            'user_id' => $recipient->id,
            'type' => $type,
            'severity' => $severity,
            'title' => $title,
            'body' => $body,
            'action_url' => $actionUrl,
            'data' => $data,
        ]);

        event(new NotificationDispatchedEvent($notification));

        return $notification;
    }
}
