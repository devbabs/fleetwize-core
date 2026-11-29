<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Models\MaintenanceAlert;
use App\Models\MaintenanceRecord;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MaintenanceSchedule extends Model
{
    use Auditable;
    //
    protected $guarded = [];

    protected $casts = [
        'active' => 'boolean',
        'baseline_started_at' => 'datetime',
    ];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function records(): HasMany
    {
        return $this->hasMany(MaintenanceRecord::class);
    }

    public function alerts(): HasMany
    {
        return $this->hasMany(MaintenanceAlert::class);
    }
}
