<?php

namespace App\Core\Http\Controllers;

use App\Core\ModuleEngine\Services\ModuleManager;
use App\Core\Tenancy\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ModuleController
{
    public function __construct(
        private readonly ModuleManager $manager,
        private readonly CompanyContext $context,
    ) {
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => $this->manager->listForTenant($this->context->tenant()),
        ]);
    }

    public function install(Request $request, string $slug): JsonResponse
    {
        $record = $this->manager->install($this->context->tenant(), $slug, $request->user());

        return response()->json(['data' => $record]);
    }

    public function enable(Request $request, string $slug): JsonResponse
    {
        $record = $this->manager->enable($this->context->tenant(), $slug, $request->user());

        return response()->json(['data' => $record]);
    }

    public function disable(Request $request, string $slug): JsonResponse
    {
        $record = $this->manager->disable($this->context->tenant(), $slug, $request->user());

        return response()->json(['data' => $record]);
    }

    public function configure(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'config' => ['required', 'array'],
        ]);

        $record = $this->manager->configure($this->context->tenant(), $slug, $data['config'], $request->user());

        return response()->json(['data' => $record]);
    }

    public function uninstall(Request $request, string $slug): JsonResponse
    {
        $data = $request->validate([
            'policy' => ['required', 'in:retain_data,export_and_purge'],
            'confirmation' => ['nullable', 'string'],
        ]);

        $result = $this->manager->uninstall(
            tenant: $this->context->tenant(),
            slug: $slug,
            policy: $data['policy'],
            confirmation: $data['confirmation'] ?? null,
            actor: $request->user(),
        );

        return response()->json(['data' => $result]);
    }
}
