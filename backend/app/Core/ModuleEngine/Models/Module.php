<?php

namespace App\Core\ModuleEngine\Models;

use Illuminate\Database\Eloquent\Model;

class Module extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $primaryKey = 'slug';

    protected $fillable = [
        'slug',
        'name',
        'version',
        'category',
        'description',
        'icon',
        'is_core',
        'dependencies',
        'manifest',
        'changelog',
    ];

    protected function casts(): array
    {
        return [
            'is_core' => 'boolean',
            'dependencies' => 'array',
            'manifest' => 'array',
            'changelog' => 'array',
        ];
    }
}
