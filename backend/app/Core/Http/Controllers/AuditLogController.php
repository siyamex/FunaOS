<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Models\AuditLog;
use App\Core\Audit\Services\AuditLogService;
use App\Core\IAM\Models\LoginHistory;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AuditLogController
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly AuditLogService $audit,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $event = trim((string) $request->query('event', ''));
        $actorEmail = trim((string) $request->query('actor_email', ''));
        $perPage = min(max((int) $request->query('per_page', 25), 5), 100);

        $logs = AuditLog::query()
            ->where('tenant_id', $this->context->tenantId())
            ->when($event !== '', fn ($q) => $q->where('event', 'like', "%{$event}%"))
            ->when($actorEmail !== '', fn ($q) => $q->where('actor_email', 'like', "%{$actorEmail}%"))
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
            ],
        ]);
    }

    public function verify(): JsonResponse
    {
        return response()->json([
            'data' => $this->audit->verifyChain($this->context->tenantId()),
        ]);
    }

    public function exportCsv(): StreamedResponse
    {
        $tenantId = $this->context->tenantId();
        $this->audit->record('audit.exported', 'audit_ledger', $tenantId);

        $rows = AuditLog::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit(1000)
            ->get(['id', 'event', 'actor_email', 'auditable_type', 'auditable_id', 'ip_address', 'record_hash', 'created_at']);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'event', 'actor_email', 'auditable_type', 'auditable_id', 'ip_address', 'record_hash', 'created_at'], ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, [
                    $r->id,
                    $this->safeCsvCell((string) $r->event),
                    $this->safeCsvCell((string) ($r->actor_email ?? 'system')),
                    $this->safeCsvCell((string) ($r->auditable_type ?? '')),
                    $this->safeCsvCell((string) ($r->auditable_id ?? '')),
                    $this->safeCsvCell((string) ($r->ip_address ?? '')),
                    $r->record_hash,
                    $r->created_at?->toIso8601String(),
                ], ',', '"', '');
            }
            fclose($out);
        }, 'funaos-audit-logs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function loginHistory(): JsonResponse
    {
        $tenantId = $this->context->tenantId();
        $entries = LoginHistory::query()
            ->where('tenant_id', $tenantId)
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $suspiciousCount = $entries->filter(fn ($e) => in_array($e->status, ['failed', 'locked'], true))->count();

        return response()->json([
            'data' => [
                'entries' => $entries,
                'suspicious_attempts_recent' => $suspiciousCount,
            ],
        ]);
    }

    private function safeCsvCell(string $value): string
    {
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
