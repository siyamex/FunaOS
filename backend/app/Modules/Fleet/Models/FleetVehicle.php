<?php

namespace App\Modules\Fleet\Models;

use App\Core\Tenancy\Traits\BelongsToCompany;
use App\Core\Tenancy\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FleetVehicle extends Model
{
    use BelongsToCompany, BelongsToTenant, HasUuids;

    protected $fillable = ['tenant_id', 'company_id', 'plate_number', 'model_name', 'odometer_km', 'status'];

    protected function casts(): array
    {
        return ['odometer_km' => 'integer'];
    }

    public function maintenanceLogs(): HasMany
    {
        return $this->hasMany(FleetMaintenanceLog::class, 'vehicle_id')->orderByDesc('service_date');
    }
}
