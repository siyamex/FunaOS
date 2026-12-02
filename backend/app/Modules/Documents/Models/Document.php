<?php

namespace App\Modules\Documents\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Document extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids, SoftDeletes;

    protected $fillable = ['tenant_id', 'company_id', 'folder', 'title', 'doc_type', 'version', 'status', 'content', 'file_path', 'file_name', 'mime_type', 'file_size_bytes', 'tags', 'created_by', 'approved_by'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'tags' => 'array'];
    }
}
