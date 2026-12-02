<?php

namespace App\Core\ModuleEngine\DTO;

final readonly class PermissionDefinition
{
    public function __construct(
        public string $key,
        public string $resource,
        public string $action,
        public string $description,
        public array $availableScopes = ['own', 'department', 'company', 'all'],
    ) {
    }

    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'resource' => $this->resource,
            'action' => $this->action,
            'description' => $this->description,
            'available_scopes' => $this->availableScopes,
        ];
    }
}
