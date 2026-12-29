<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'vehicle_id',
    'event_type',
    'fuel_litres',
    'fuel_percent',
    'odometer_km',
    'latitude',
    'longitude',
    'source',
    'recorded_at',
])]

class VehicleFuelSnapshot extends Model
{
    //
    public const EVENT_IGNITION_ON = 'ignition_on';

    public const EVENT_IGNITION_OFF = 'ignition_off';

    protected function casts(): array
    {
        return [
            'fuel_litres' => 'float',
            'fuel_percent' => 'integer',
            'odometer_km' => 'float',
            'latitude' => 'float',
            'longitude' => 'float',
            'recorded_at' => 'datetime',
        ];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
