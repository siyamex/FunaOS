<?php

namespace App\Core\ModuleEngine\DTO;

final readonly class NavigationItem
{
    public function __construct(
        public string $id,
        public string $label,
        public string $path,
        public string $icon,
        public string $group = 'Workspace',
        public ?string $permission = null,
        public int $order = 100,
    ) {
    }

    public function toArray(string $moduleSlug): array
    {
        return [
            'id' => $this->id,
            'module_slug' => $moduleSlug,
            'label' => $this->label,
            'path' => $this->path,
            'icon' => $this->icon,
            'group' => $this->group,
            'permission' => $this->permission,
            'order' => $this->order,
        ];
    }
}
