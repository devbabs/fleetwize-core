<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string $shape
 * @property numeric|null $center_latitude
 * @property numeric|null $center_longitude
 * @property float|null $radius_meters
 * @property array<int, array{0: float, 1: float}>|null $polygon
 * @property int|null $traccar_geofence_id
 * @property string|null $color
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Company $company
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Vehicle> $vehicles
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'company_id',
    'name',
    'shape',
    'center_latitude',
    'center_longitude',
    'radius_meters',
    'polygon',
    'traccar_geofence_id',
    'color',
    'rule_type',
    'alert_on_enter',
    'alert_on_exit',
    'alarm_on_breach',
    'notify_email',
    'notification_emails',
    'is_active',
])]
class Geofence extends Model
{
    public const RULE_AUTHORIZED = 'authorized'; // Stay inside -> exit is a breach

    public const RULE_RESTRICTED = 'restricted'; // Keep out -> entry is a breach

    public const RULE_MONITOR = 'monitor';       // Track entry/exit only -> no breach alarm

    protected function casts(): array
    {
        return [
            'center_latitude' => 'float',
            'center_longitude' => 'float',
            'radius_meters' => 'float',
            'polygon' => 'array',
            'alert_on_enter' => 'boolean',
            'alert_on_exit' => 'boolean',
            'alarm_on_breach' => 'boolean',
            'notify_email' => 'boolean',
            'notification_emails' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function vehicles(): BelongsToMany
    {
        return $this->belongsToMany(Vehicle::class, 'vehicle_geofences')
            ->withPivot(['rule_type', 'alert_on_enter', 'alert_on_exit', 'alarm_on_breach'])
            ->withTimestamps();
    }

    public function alarms(): HasMany
    {
        return $this->hasMany(VehicleAlarm::class);
    }

    public function isBreach(string $eventType, ?string $ruleOverride = null): bool
    {
        $rule = $ruleOverride ?? $this->rule_type ?? self::RULE_AUTHORIZED;

        return match ($rule) {
            self::RULE_AUTHORIZED => $eventType === 'geofenceExit',
            self::RULE_RESTRICTED => $eventType === 'geofenceEnter',
            default => false,
        };
    }
}
