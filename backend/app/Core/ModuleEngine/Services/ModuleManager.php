<?php

namespace App\Core\ModuleEngine\Services;

use App\Core\Audit\Services\AuditLogService;
use App\Core\ModuleEngine\Models\TenantModule;
use App\Core\Shared\Exceptions\DomainException;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Manages tenant module lifecycle with dependency checks, configuration validation,
 * and safe non-destructive uninstallation by default.
 */
final class ModuleManager
{
    public function __construct(
        private readonly ModuleRegistry $registry,
        private readonly AuditLogService $audit,
    ) {
    }

    public function listForTenant(Tenant $tenant): array
    {
        $this->registry->syncCatalog();
        $installed = TenantModule::query()
            ->where('tenant_id', $tenant->id)
            ->get()
            ->keyBy('module_slug');

        $dependentsMap = $this->buildDependentsMap();
        $items = [];

        foreach ($this->registry->all() as $slug => $module) {
            $manifest = $module->manifest();
            $tm = $installed->get($slug);

            $items[] = [
                ...$manifest->toArray(),
                'status' => $tm?->status ?? 'not_installed',
                'installed_version' => $tm?->installed_version,
                'config' => $tm?->config ?? $this->defaultConfig($manifest->settingsSchema),
                'installed_at' => $tm?->installed_at?->toIso8601String(),
                'enabled_at' => $tm?->enabled_at?->toIso8601String(),
                'dependents' => $dependentsMap[$slug] ?? [],
                'health' => [
                    'status' => ($tm?->status === 'enabled' || $manifest->isCore) ? 'healthy' : 'inactive',
                    'dependencies_satisfied' => $this->areDependenciesEnabled($tenant->id, $manifest->dependencies),
                ],
            ];
        }

        return $items;
    }

    public function install(Tenant $tenant, string $slug, ?User $actor = null, bool $enableImmediately = true): TenantModule
    {
        $module = $this->getModuleOrFail($slug);
        $manifest = $module->manifest();

        foreach ($manifest->dependencies as $depSlug) {
            $depInstalled = TenantModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('module_slug', $depSlug)
                ->whereIn('status', ['installed_disabled', 'enabled'])
                ->exists();

            if (! $depInstalled) {
                throw new DomainException(
                    "Cannot install [{$slug}]: required dependency [{$depSlug}] is not installed.",
                    'MODULE_DEPENDENCY_MISSING',
                    422,
                    ['missing_dependency' => $depSlug],
                );
            }
        }

        return DB::transaction(function () use ($tenant, $module, $manifest, $actor, $enableImmediately) {
            $this->registry->syncCatalog();

            $existing = TenantModule::query()
                ->where('tenant_id', $tenant->id)
                ->where('module_slug', $manifest->slug)
                ->first();

            $defaultConfig = $this->defaultConfig($manifest->settingsSchema);

            $record = TenantModule::query()->updateOrCreate(
                ['tenant_id' => $tenant->id, 'module_slug' => $manifest->slug],
                [
                    'status' => $enableImmediately ? 'enabled' : 'installed_disabled',
                    'installed_version' => $manifest->version,
                    'config' => $existing?->config ?? $defaultConfig,
                    'installed_at' => $existing?->installed_at ?? now(),
                    'enabled_at' => $enableImmediately ? now() : $existing?->enabled_at,
                    'uninstalled_at' => null,
                    'installed_by' => $actor?->id,
                ],
            );

            $module->onInstall($tenant);
            if ($enableImmediately) {
                if (! $this->areDependenciesEnabled($tenant->id, $manifest->dependencies)) {
                    throw new DomainException(
                        "Cannot enable [{$manifest->slug}] because a required dependency is disabled.",
                        'MODULE_DEPENDENCY_DISABLED',
                        422,
                    );
                }
                $module->onEnable($tenant);
            }

            $this->audit->record(
                event: 'module.installed',
                auditableType: 'module',
                auditableId: $manifest->slug,
                newValues: ['status' => $record->status, 'version' => $manifest->version],
                tenantId: $tenant->id,
                actor: $actor,
            );

            return $record;
        });
    }

    public function enable(Tenant $tenant, string $slug, ?User $actor = null): TenantModule
    {
        $module = $this->getModuleOrFail($slug);
        $manifest = $module->manifest();

        $record = TenantModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('module_slug', $slug)
            ->first();

        if (! $record || $record->status === 'uninstalled_retained') {
            return $this->install($tenant, $slug, $actor, true);
        }

        if (! $this->areDependenciesEnabled($tenant->id, $manifest->dependencies)) {
            throw new DomainException(
                "Cannot enable [{$slug}]: all dependencies must be enabled first.",
                'MODULE_DEPENDENCY_DISABLED',
                422,
            );
        }

        $record->update([
            'status' => 'enabled',
            'enabled_at' => now(),
            'disabled_at' => null,
        ]);

        $module->onEnable($tenant);

        $this->audit->record(
            event: 'module.enabled',
            auditableType: 'module',
            auditableId: $slug,
            newValues: ['status' => 'enabled'],
            tenantId: $tenant->id,
            actor: $actor,
        );

        return $record->fresh();
    }

    public function disable(Tenant $tenant, string $slug, ?User $actor = null): TenantModule
    {
        $module = $this->getModuleOrFail($slug);
        $manifest = $module->manifest();

        if ($manifest->isCore) {
            throw new DomainException("Core module [{$slug}] cannot be disabled.", 'CORE_MODULE_PROTECTED', 422);
        }

        $activeDependents = $this->activeDependentsFor($tenant->id, $slug);
        if ($activeDependents !== []) {
            throw new DomainException(
                "Cannot disable [{$slug}] while enabled modules depend on it: " . implode(', ', $activeDependents),
                'MODULE_HAS_DEPENDENTS',
                422,
                ['dependents' => $activeDependents],
            );
        }

        $record = TenantModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('module_slug', $slug)
            ->firstOrFail();

        $record->update([
            'status' => 'installed_disabled',
            'disabled_at' => now(),
        ]);

        $module->onDisable($tenant);

        $this->audit->record(
            event: 'module.disabled',
            auditableType: 'module',
            auditableId: $slug,
            newValues: ['status' => 'installed_disabled'],
            tenantId: $tenant->id,
            actor: $actor,
        );

        return $record->fresh();
    }

    public function configure(Tenant $tenant, string $slug, array $config, ?User $actor = null): TenantModule
    {
        $module = $this->getModuleOrFail($slug);
        $manifest = $module->manifest();

        $record = TenantModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('module_slug', $slug)
            ->first();

        if (! $record) {
            throw new DomainException("Module [{$slug}] is not installed.", 'MODULE_NOT_INSTALLED', 422);
        }

        $validated = [];
        foreach ($manifest->settingsSchema as $key => $schema) {
            if (! array_key_exists($key, $config)) {
                $validated[$key] = $record->config[$key] ?? ($schema['default'] ?? null);
                continue;
            }
            $validated[$key] = match ($schema['type'] ?? 'string') {
                'boolean' => (bool) $config[$key],
                'integer' => (int) $config[$key],
                default => $config[$key],
            };
        }

        $old = $record->config;
        $record->update(['config' => $validated]);

        $this->audit->record(
            event: 'module.configured',
            auditableType: 'module',
            auditableId: $slug,
            oldValues: $old,
            newValues: $validated,
            tenantId: $tenant->id,
            actor: $actor,
        );

        return $record->fresh();
    }

    /**
     * Safe uninstall: never silently deletes user data.
     *
     * @return array{module: TenantModule, policy: string, export_snapshot: array|null}
     */
    public function uninstall(
        Tenant $tenant,
        string $slug,
        string $policy = 'retain_data',
        ?string $confirmation = null,
        ?User $actor = null,
    ): array {
        $module = $this->getModuleOrFail($slug);
        $manifest = $module->manifest();

        if ($manifest->isCore) {
            throw new DomainException("Core module [{$slug}] cannot be uninstalled.", 'CORE_MODULE_PROTECTED', 422);
        }

        if (! in_array($policy, ['retain_data', 'export_and_purge'], true)) {
            throw new DomainException('Invalid uninstall policy. Use retain_data or export_and_purge.', 'INVALID_POLICY', 422);
        }

        $installedDependents = $this->installedDependentsFor($tenant->id, $slug);
        if ($installedDependents !== []) {
            throw new DomainException(
                "Cannot uninstall [{$slug}] while dependent modules are installed: " . implode(', ', $installedDependents),
                'MODULE_HAS_DEPENDENTS',
                422,
                ['dependents' => $installedDependents],
            );
        }

        if ($policy === 'export_and_purge' && $confirmation !== "UNINSTALL {$slug}") {
            throw new DomainException(
                "Destructive uninstall requires confirmation text: UNINSTALL {$slug}",
                'CONFIRMATION_REQUIRED',
                422,
            );
        }

        $record = TenantModule::query()
            ->where('tenant_id', $tenant->id)
            ->where('module_slug', $slug)
            ->firstOrFail();

        $exportSnapshot = $module->onUninstall($tenant, $policy);

        if ($policy === 'export_and_purge') {
            $record->delete();
        } else {
            $record->update([
                'status' => 'uninstalled_retained',
                'uninstalled_at' => now(),
                'disabled_at' => now(),
            ]);
        }

        $this->audit->record(
            event: 'module.uninstalled',
            auditableType: 'module',
            auditableId: $slug,
            newValues: [
                'policy' => $policy,
                'data_retained' => $policy === 'retain_data',
            ],
            metadata: ['export_count' => is_array($exportSnapshot) ? count($exportSnapshot) : 0],
            tenantId: $tenant->id,
            actor: $actor,
        );

        return [
            'module' => $record,
            'policy' => $policy,
            'export_snapshot' => $policy === 'export_and_purge' ? $exportSnapshot : null,
        ];
    }

    private function getModuleOrFail(string $slug)
    {
        if (! $this->registry->has($slug)) {
            throw new DomainException("Module [{$slug}] does not exist.", 'MODULE_NOT_FOUND', 404);
        }

        return $this->registry->get($slug);
    }

    private function areDependenciesEnabled(string $tenantId, array $dependencies): bool
    {
        if ($dependencies === []) {
            return true;
        }

        $enabledCount = TenantModule::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('module_slug', $dependencies)
            ->where('status', 'enabled')
            ->count();

        return $enabledCount === count($dependencies);
    }

    private function buildDependentsMap(): array
    {
        $map = [];
        foreach ($this->registry->all() as $slug => $module) {
            foreach ($module->manifest()->dependencies as $dep) {
                $map[$dep][] = $slug;
            }
        }

        return $map;
    }

    private function activeDependentsFor(string $tenantId, string $targetSlug): array
    {
        $enabledSlugs = $this->registry->enabledSlugsForTenant($tenantId)->all();
        $dependents = [];

        foreach ($enabledSlugs as $slug) {
            if ($slug === $targetSlug || ! $this->registry->has($slug)) {
                continue;
            }
            if (in_array($targetSlug, $this->registry->get($slug)->manifest()->dependencies, true)) {
                $dependents[] = $slug;
            }
        }

        return $dependents;
    }

    private function installedDependentsFor(string $tenantId, string $targetSlug): array
    {
        $installed = TenantModule::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('status', ['installed_disabled', 'enabled'])
            ->pluck('module_slug')
            ->all();

        $dependents = [];
        foreach ($installed as $slug) {
            if ($slug === $targetSlug || ! $this->registry->has($slug)) {
                continue;
            }
            if (in_array($targetSlug, $this->registry->get($slug)->manifest()->dependencies, true)) {
                $dependents[] = $slug;
            }
        }

        return $dependents;
    }

    private function defaultConfig(array $settingsSchema): array
    {
        $defaults = [];
        foreach ($settingsSchema as $key => $def) {
            $defaults[$key] = $def['default'] ?? null;
        }

        return $defaults;
    }
}
