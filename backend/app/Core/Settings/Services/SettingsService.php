<?php

namespace App\Core\Settings\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Settings\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;

/**
 * Hierarchical settings resolver: user -> company -> tenant -> system.
 */
final class SettingsService
{
    public function __construct(private readonly AuditLogService $audit)
    {
    }

    public function getAllEffective(string $tenantId, ?string $companyId = null, ?string $userId = null): array
    {
        $rows = Setting::query()
            ->where(function ($q) use ($tenantId) {
                $q->whereNull('tenant_id')->orWhere('tenant_id', $tenantId);
            })
            ->where(function ($q) use ($companyId) {
                $q->whereNull('company_id');
                if ($companyId) {
                    $q->orWhere('company_id', $companyId);
                }
            })
            ->where(function ($q) use ($userId) {
                $q->whereNull('user_id');
                if ($userId) {
                    $q->orWhere('user_id', $userId);
                }
            })
            ->orderByRaw('CASE WHEN tenant_id IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN company_id IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw('CASE WHEN user_id IS NULL THEN 0 ELSE 1 END')
            ->get();

        $effective = [];
        foreach ($rows as $row) {
            $scope = $row->user_id ? 'user' : ($row->company_id ? 'company' : ($row->tenant_id ? 'tenant' : 'system'));
            $value = $row->is_encrypted ? '[ENCRYPTED]' : ($row->value['v'] ?? $row->value);

            $effective["{$row->group}.{$row->key}"] = [
                'group' => $row->group,
                'key' => $row->key,
                'value' => $value,
                'scope' => $scope,
                'is_encrypted' => $row->is_encrypted,
            ];
        }

        return array_values($effective);
    }

    public function getTenantSetting(string $group, string $key, string $tenantId): mixed
    {
        $row = Setting::query()
            ->where('tenant_id', $tenantId)
            ->whereNull('company_id')
            ->whereNull('user_id')
            ->where('group', $group)
            ->where('key', $key)
            ->first();

        if (! $row) {
            return null;
        }

        $raw = $row->value['v'] ?? $row->value;

        return $row->is_encrypted && is_string($raw) ? Crypt::decryptString($raw) : $raw;
    }

    public function set(
        string $group,
        string $key,
        mixed $value,
        ?string $tenantId,
        ?string $companyId = null,
        ?string $userId = null,
        bool $encrypt = false,
        ?User $actor = null,
    ): Setting {
        $storedValue = $encrypt
            ? ['v' => Crypt::encryptString((string) $value)]
            : ['v' => $value];

        $existing = Setting::query()
            ->where('tenant_id', $tenantId)
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->where('group', $group)
            ->where('key', $key)
            ->first();

        $old = $existing?->is_encrypted ? ['v' => '[ENCRYPTED]'] : $existing?->value;

        $setting = Setting::query()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'user_id' => $userId,
                'group' => $group,
                'key' => $key,
            ],
            [
                'value' => $storedValue,
                'is_encrypted' => $encrypt,
                'updated_by' => $actor?->id,
            ],
        );

        $this->audit->record(
            event: 'settings.updated',
            auditableType: 'setting',
            auditableId: "{$group}.{$key}",
            oldValues: $old,
            newValues: $encrypt ? ['v' => '[ENCRYPTED]'] : $storedValue,
            tenantId: $tenantId,
            companyId: $companyId,
            actor: $actor,
        );

        return $setting;
    }
}
