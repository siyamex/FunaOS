<?php

namespace App\Core\ModuleEngine\DTO;

final readonly class ModuleManifest
{
    /**
     * @param  list<string>  $dependencies
     * @param  list<PermissionDefinition>  $permissions
     * @param  list<NavigationItem>  $navigation
     * @param  array<string, array{type: string, label: string, default: mixed, description?: string}>  $settingsSchema
     * @param  list<string>  $searchProviders
     * @param  list<array{version: string, date: string, notes: list<string>}>  $changelog
     */
    public function __construct(
        public string $slug,
        public string $name,
        public string $version,
        public string $category,
        public string $description,
        public string $icon = 'box',
        public bool $isCore = false,
        public array $dependencies = [],
        public array $permissions = [],
        public array $navigation = [],
        public array $settingsSchema = [],
        public array $searchProviders = [],
        public array $changelog = [],
    ) {
    }

    public function toArray(): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'version' => $this->version,
            'category' => $this->category,
            'description' => $this->description,
            'icon' => $this->icon,
            'is_core' => $this->isCore,
            'dependencies' => $this->dependencies,
            'permissions' => array_map(fn (PermissionDefinition $p) => $p->toArray(), $this->permissions),
            'navigation' => array_map(fn (NavigationItem $n) => $n->toArray($this->slug), $this->navigation),
            'settings_schema' => $this->settingsSchema,
            'search_providers' => $this->searchProviders,
            'changelog' => $this->changelog,
        ];
    }
}
