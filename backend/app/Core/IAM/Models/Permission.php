<?php

namespace App\Core\IAM\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $fillable = [
        'module_slug',
        'key',
        'resource',
        'action',
        'description',
        'available_scopes',
    ];

    protected function casts(): array
    {
        return [
            'available_scopes' => 'array',
        ];
    }
}
