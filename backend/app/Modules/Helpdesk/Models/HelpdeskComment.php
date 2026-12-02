<?php

namespace App\Modules\Helpdesk\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class HelpdeskComment extends Model
{
    use HasUuids;

    protected $fillable = ['ticket_id', 'user_id', 'is_internal', 'body'];

    protected function casts(): array
    {
        return ['is_internal' => 'boolean'];
    }
}
