<?php

namespace App\Core\Http\Controllers;

use App\Core\Audit\Services\AuditLogService;
use App\Core\Settings\Services\SettingsService;
use App\Core\Shared\CsvExport;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingsController
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly CompanyContext $context,
        private readonly AuditLogService $audit,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json([
            'data' => $this->settings->getAllEffective(
                tenantId: $this->context->tenantId(),
                companyId: $this->context->companyId(),
                userId: $user->id,
            ),
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();

        $effective = $this->settings->getAllEffective(
            tenantId: $this->context->tenantId(),
            companyId: $this->context->companyId(),
            userId: $user->id,
        );

        $rows = array_map(function (array $s) {
            $rawVal = $s['value'];
            $formatted = is_scalar($rawVal) || $rawVal === null
                ? (is_bool($rawVal) ? ($rawVal ? 'true' : 'false') : (string) ($rawVal ?? ''))
                : (string) json_encode($rawVal, JSON_UNESCAPED_UNICODE);

            return [
                (string) $s['group'],
                (string) $s['key'],
                (string) $s['scope'],
                $s['is_encrypted'] ? 'Yes' : 'No',
                $s['is_encrypted'] ? '[ENCRYPTED]' : $formatted,
            ];
        }, $effective);

        $this->audit->record(
            event: 'settings.exported',
            auditableType: 'setting',
            auditableId: $this->context->companyId(),
            newValues: ['row_count' => count($rows)],
            actor: $user,
            request: $request,
        );

        return CsvExport::streamDownload(
            'effective-settings-' . now()->format('Y-m-d') . '.csv',
            ['Group', 'Key', 'Scope', 'Encrypted', 'Effective Value'],
            $rows,
        );
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'group' => ['required', 'string', 'max:64'],
            'key' => ['required', 'string', 'max:128'],
            'value' => ['present'],
            'scope' => ['required', 'in:tenant,company,user'],
            'encrypt' => ['sometimes', 'boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();

        $companyId = $data['scope'] === 'company' ? $this->context->companyId() : null;
        $userId = $data['scope'] === 'user' ? $user->id : null;

        $setting = $this->settings->set(
            group: $data['group'],
            key: $data['key'],
            value: $data['value'],
            tenantId: $this->context->tenantId(),
            companyId: $companyId,
            userId: $userId,
            encrypt: (bool) ($data['encrypt'] ?? false),
            actor: $user,
        );

        return response()->json(['data' => $setting]);
    }
}
