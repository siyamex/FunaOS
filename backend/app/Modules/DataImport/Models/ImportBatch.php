<?php

namespace App\Modules\DataImport\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class ImportBatch extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'entity_type', 'status', 'total_rows', 'valid_rows', 'duplicate_rows', 'error_rows', 'preview_payload', 'committed_count', 'created_record_ids', 'created_by'];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'error_rows' => 'integer',
            'preview_payload' => 'array',
            'committed_count' => 'integer',
            'created_record_ids' => 'array',
        ];
    }
}
