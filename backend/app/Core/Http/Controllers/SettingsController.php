<?php

namespace App\Core\Http\Controllers;

use App\Core\Settings\Services\SettingsService;
use App\Core\Tenancy\CompanyContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly CompanyContext $context,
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
