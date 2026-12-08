<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'company_id',
    'vehicle_id',
    'vendor_id',
    'meter_reading',
    'date',
    'litres',
    'price_per_litre',
    'reference',
])]
class VehicleFuelEntry extends Model
{
    use Auditable;

    protected static function booted(): void
    {
        static::creating(function (VehicleFuelEntry $entry): void {
            if (! $entry->company_id && $entry->vehicle_id) {
                $entry->company_id = Vehicle::whereKey($entry->vehicle_id)->value('company_id');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'litres' => 'float',
            'price_per_litre' => 'float',
            'meter_reading' => 'float',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}