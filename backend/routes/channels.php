<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{id}', function (User $user, string $id): bool {
    return (string) $user->id === $id;
});

Broadcast::channel('tenant.{tenantId}', function (User $user, string $tenantId): bool {
    return (string) $user->tenant_id === $tenantId && $user->status === 'active';
});
