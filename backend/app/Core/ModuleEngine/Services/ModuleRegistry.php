<?php

namespace App\Core\ModuleEngine\Services;

use App\Core\IAM\Models\Permission;
use App\Core\ModuleEngine\Contracts\ModuleInterface;
use App\Core\ModuleEngine\Models\Module;
use App\Core\ModuleEngine\Models\TenantModule;
use Illuminate\Support\Collection;
use InvalidArgumentException;

final class ModuleRegistry
{
    /** @var array<string, ModuleInterface> */
    private array $modules = [];

    public function register(ModuleInterface $module): void
    {
        $slug = $module->slug();
        if (isset($this->modules[$slug])) {
            return;
        }

        $this->modules[$slug] = $module;
    }

    /**
     * @return array<string, ModuleInterface>
     */
    public function all(): array
    {
        return $this->modules;
    }

    public function get(string $slug): ModuleInterface
    {
        if (! isset($this->modules[$slug])) {
            throw new InvalidArgumentException("Module [{$slug}] is not registered.");
        }

        return $this->modules[$slug];
    }

    public function has(string $slug): bool
    {
        return isset($this->modules[$slug]);
    }

    /**
     * Synchronizes registered module manifests & permissions into database catalog.
     */
    public function syncCatalog(): void
    {
        foreach ($this->modules as $module) {
            $manifest = $module->manifest();

            Module::query()->updateOrCreate(
                ['slug' => $manifest->slug],
                [
                    'name' => $manifest->name,
                    'version' => $manifest->version,
                    'category' => $manifest->category,
                    'description' => $manifest->description,
                    'icon' => $manifest->icon,
                    'is_core' => $manifest->isCore,
                    'dependencies' => $manifest->dependencies,
                    'manifest' => $manifest->toArray(),
                    'changelog' => $manifest->changelog,
                ],
            );

            foreach ($manifest->permissions as $perm) {
                Permission::query()->updateOrCreate(
                    ['key' => $perm->key],
                    [
                        'module_slug' => $manifest->slug,
                        'resource' => $perm->resource,
                        'action' => $perm->action,
                        'description' => $perm->description,
                        'available_scopes' => $perm->availableScopes,
                    ],
                );
            }
        }
    }

    public function isEnabledForTenant(string $tenantId, string $slug): bool
    {
        return TenantModule::query()
            ->where('tenant_id', $tenantId)
            ->where('module_slug', $slug)
            ->where('status', 'enabled')
            ->exists();
    }

    public function enabledSlugsForTenant(string $tenantId): Collection
    {
        return TenantModule::query()
            ->where('tenant_id', $tenantId)
            ->where('status', 'enabled')
            ->pluck('module_slug');
    }

    /**
     * Returns sorted navigation items for all modules currently enabled for a tenant.
     *
     * @return list<array<string, mixed>>
     */
    public function enabledNavigationForTenant(string $tenantId): array
    {
        $enabledSlugs = $this->enabledSlugsForTenant($tenantId)->all();
        $items = [];

        foreach ($enabledSlugs as $slug) {
            if (! $this->has($slug)) {
                continue;
            }
            foreach ($this->get($slug)->manifest()->navigation as $nav) {
                $items[] = $nav->toArray($slug);
            }
        }

        usort($items, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $items;
    }

    /**
     * Returns all SearchProviderInterface class names from enabled modules.
     *
     * @return list<class-string>
     */
    public function enabledSearchProvidersForTenant(string $tenantId): array
    {
        $enabledSlugs = $this->enabledSlugsForTenant($tenantId)->all();
        $providers = [];

        foreach ($enabledSlugs as $slug) {
            if (! $this->has($slug)) {
                continue;
            }
            foreach ($this->get($slug)->manifest()->searchProviders as $providerClass) {
                $providers[] = $providerClass;
            }
        }

        return array_values(array_unique($providers));
    }
}
