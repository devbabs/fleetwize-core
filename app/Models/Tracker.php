<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tracker extends Model
{
    public const STATUS_IN_STOCK = 'in_stock';
    public const STATUS_ASSIGNED = 'assigned';
    public const STATUS_INSTALLED = 'installed';
    public const STATUS_FAULTY = 'faulty';
    public const STATUS_RETIRED = 'retired';

    protected $fillable = [
        'imei',
        'serial_number',
        'model',
        'protocol',
        'sim_number',
        'sim_iccid',
        'sim_provider',
        'firmware_version',
        'status',
        'company_id',
        'agent_id',
        'vehicle_id',
        'traccar_device_id',
        'notes',
        'assigned_at',
        'installed_at',
    ];

    protected function casts(): array
    {
        return [
            'assigned_at' => 'datetime',
            'installed_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
