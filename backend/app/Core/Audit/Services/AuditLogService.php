<?php

namespace App\Core\Audit\Services;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Append-only, tamper-evident hash-chained audit log recorder & verifier.
 */
final class AuditLogService
{
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'mfa_secret',
        'mfa_recovery_codes',
        'secret',
        'secret_encrypted',
        'token',
        'api_key',
        'authorization',
    ];

    public function __construct(private readonly CompanyContext $context)
    {
    }

    public function record(
        string $event,
        ?string $auditableType = null,
        ?string $auditableId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        array $metadata = [],
        ?string $tenantId = null,
        ?string $companyId = null,
        ?User $actor = null,
        ?Request $request = null,
    ): AuditLog {
        $resolvedTenantId = $tenantId ?? $this->context->tenantId() ?? $actor?->tenant_id ?? '00000000-0000-0000-0000-000000000000';
        $resolvedCompanyId = $companyId ?? $this->context->companyId();
        $resolvedActor = $actor ?? $this->context->user();
        $req = $request ?? (app()->bound('request') ? request() : null);

        $sanitizedOld = $oldValues !== null ? $this->redact($oldValues) : null;
        $sanitizedNew = $newValues !== null ? $this->redact($newValues) : null;
        $sanitizedMeta = $this->redact($metadata);

        return DB::transaction(function () use (
            $resolvedTenantId,
            $resolvedCompanyId,
            $resolvedActor,
            $event,
            $auditableType,
            $auditableId,
            $sanitizedOld,
            $sanitizedNew,
            $sanitizedMeta,
            $req,
        ) {
            $last = AuditLog::query()
                ->where('tenant_id', $resolvedTenantId)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            $prevHash = $last?->record_hash ?? str_repeat('0', 64);
            $timestamp = now()->utc();
            $timestampIso = $timestamp->format('Y-m-d\TH:i:s\Z');

            $recordHash = $this->computeHash(
                prevHash: $prevHash,
                tenantId: $resolvedTenantId,
                companyId: $resolvedCompanyId,
                actorId: $resolvedActor?->id,
                event: $event,
                auditableType: $auditableType,
                auditableId: $auditableId,
                oldValues: $sanitizedOld,
                newValues: $sanitizedNew,
                createdAtIso: $timestampIso,
            );

            return AuditLog::query()->create([
                'tenant_id' => $resolvedTenantId,
                'company_id' => $resolvedCompanyId,
                'actor_id' => $resolvedActor?->id,
                'actor_email' => $resolvedActor?->email,
                'event' => $event,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableId,
                'old_values' => $sanitizedOld,
                'new_values' => $sanitizedNew,
                'metadata' => $sanitizedMeta,
                'ip_address' => $req?->ip(),
                'user_agent' => $req?->userAgent(),
                'prev_hash' => $prevHash,
                'record_hash' => $recordHash,
                'created_at' => $timestamp,
            ]);
        });
    }

    /**
     * Verifies the cryptographic SHA-256 chain for a tenant's audit log.
     *
     * @return array{valid: bool, checked_count: int, broken_at_id: int|null}
     */
    public function verifyChain(string $tenantId): array
    {
        $expectedPrev = str_repeat('0', 64);
        $checked = 0;

        $logs = AuditLog::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('id')
            ->cursor();

        foreach ($logs as $log) {
            $checked++;
            if ($log->prev_hash !== $expectedPrev) {
                return [
                    'valid' => false,
                    'checked_count' => $checked,
                    'broken_at_id' => $log->id,
                ];
            }

            $expectedHash = $this->computeHash(
                prevHash: $log->prev_hash,
                tenantId: $log->tenant_id,
                companyId: $log->company_id,
                actorId: $log->actor_id,
                event: $log->event,
                auditableType: $log->auditable_type,
                auditableId: $log->auditable_id,
                oldValues: $log->old_values,
                newValues: $log->new_values,
                createdAtIso: $log->created_at->utc()->format('Y-m-d\TH:i:s\Z'),
            );

            if (! hash_equals($expectedHash, $log->record_hash)) {
                return [
                    'valid' => false,
                    'checked_count' => $checked,
                    'broken_at_id' => $log->id,
                ];
            }

            $expectedPrev = $log->record_hash;
        }

        return [
            'valid' => true,
            'checked_count' => $checked,
            'broken_at_id' => null,
        ];
    }

    private function computeHash(
        string $prevHash,
        string $tenantId,
        ?string $companyId,
        ?string $actorId,
        string $event,
        ?string $auditableType,
        ?string $auditableId,
        ?array $oldValues,
        ?array $newValues,
        string $createdAtIso,
    ): string {
        $payload = json_encode([
            'prev_hash' => $prevHash,
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'actor_id' => $actorId,
            'event' => $event,
            'auditable_type' => $auditableType,
            'auditable_id' => $auditableId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'created_at' => $createdAtIso,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash('sha256', (string) $payload);
    }

    private function redact(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if (is_string($key) && in_array(strtolower($key), self::REDACTED_KEYS, true)) {
                $result[$key] = '[REDACTED]';
            } elseif (is_array($value)) {
                $result[$key] = $this->redact($value);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
