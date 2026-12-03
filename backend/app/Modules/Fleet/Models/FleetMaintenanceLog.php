<?php

namespace App\Modules\Fleet\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class FleetMaintenanceLog extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'vehicle_id', 'service_date', 'service_type', 'cost', 'odometer_km', 'fuel_liters', 'notes'];

    protected function casts(): array
    {
        return ['service_date' => 'date', 'odometer_km' => 'integer'];
    }
}
