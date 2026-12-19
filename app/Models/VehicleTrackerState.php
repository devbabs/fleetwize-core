<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Latest-known live telemetry per vehicle, upserted from the Traccar middleware webhook.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property numeric|null $latitude
 * @property numeric|null $longitude
 * @property float|null $speed
 * @property float|null $heading
 * @property bool|null $ignition_on
 * @property float|null $battery_voltage
 * @property float|null $fuel_level
 * @property int|null $engine_rpm
 * @property float|null $engine_load
 * @property float|null $obd_speed
 * @property bool|null $is_moving
 * @property float|null $battery_level
 * @property int|null $satellite_count
 * @property int|null $signal_strength
 * @property float|null $engine_hours
 * @property bool|null $is_blocked
 * @property bool|null $is_charging
 * @property CarbonImmutable|null $reported_at
 * @property array<array-key, mixed>|null $raw_payload
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Vehicle|null $vehicle
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereBatteryVoltage($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereFuelLevel($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereHeading($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereIgnitionOn($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereLatitude($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereLongitude($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereRawPayload($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereReportedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereSpeed($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|VehicleTrackerState whereVehicleId($value)
 *
 * @mixin \Eloquent
 */
#[Fillable([
    'vehicle_id', 'latitude', 'longitude', 'speed', 'heading', 'ignition_on', 'battery_voltage',
    'fuel_level', 'reported_at', 'raw_payload', 'engine_rpm', 'engine_load', 'obd_speed', 'is_moving',
    'battery_level', 'satellite_count', 'signal_strength', 'engine_hours', 'is_blocked', 'is_charging',
    'unique_id', 'device_status', 'protocol', 'altitude', 'gps_valid', 'device_time', 'server_time', 'odometer',
    'obd_odometer', 'total_distance', 'hard_cornering_count', 'hard_acceleration_count', 'hard_deceleration_count',
])]
class VehicleTrackerState extends Model
{
    public const ONLINE_THRESHOLD_MINUTES = 15;

    public const TRACKER_ONLINE = 'online';
    public const TRACKER_OFFLINE = 'offline';

    public const ACTIVITY_MOVING = 'moving';
    public const ACTIVITY_IDLING = 'idling';
    public const ACTIVITY_PARKED = 'parked';
    public const ACTIVITY_OFFLINE = 'offline';

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'speed' => 'float',
            'heading' => 'float',
            'ignition_on' => 'boolean',
            'battery_voltage' => 'float',
            'tracker_battery_voltage' => 'float',
            'fuel_level' => 'float',
            'fuel_level_percent' => 'integer',
            'fuel_consumed' => 'float',
            'reported_at' => 'datetime',
            'raw_payload' => 'array',
            'engine_rpm' => 'integer',
            'engine_load' => 'float',
            'coolant_temp' => 'float',
            'obd_speed' => 'float',
            'is_moving' => 'boolean',
            'battery_level' => 'float',
            'satellite_count' => 'integer',
            'signal_strength' => 'integer',
            'engine_hours' => 'float',
            'is_blocked' => 'boolean',
            'is_charging' => 'boolean',
            'unique_id' => 'string',
            'device_status' => 'string',
            'protocol' => 'string',
            'altitude' => 'float',
            'gps_valid' => 'boolean',
            'device_time' => 'datetime',
            'server_time' => 'datetime',
            'odometer' => 'integer',
            'obd_odometer' => 'integer',
            'total_distance' => 'float',
            'hard_cornering_count' => 'integer',
            'hard_acceleration_count' => 'integer',
            'hard_deceleration_count' => 'integer',
            'dtc_count' => 'integer',
            'dtc_codes' => 'string',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function isOnline(): bool
    {
        return $this->reported_at?->gt(now()->subMinutes(self::ONLINE_THRESHOLD_MINUTES)) ?? false;
    }

    public function trackerStatus(): string
    {
        return $this->isOnline() ? self::TRACKER_ONLINE : self::TRACKER_OFFLINE;
    }

    /**
     * Strict engine idling check: tracker online, ignition explicitly ON, and stationary.
     */
    public function isIdling(): bool
    {
        if (! $this->isOnline()) {
            return false;
        }

        if ($this->ignition_on !== true) {
            return false;
        }

        return (float) ($this->speed ?? 0) <= 5.0;
    }

    public function activityStatus(): string
    {
        if (! $this->isOnline()) {
            return self::ACTIVITY_OFFLINE;
        }

        if ($this->speed !== null && (float) $this->speed > 5.0) {
            return self::ACTIVITY_MOVING;
        }

        if ($this->ignition_on === true) {
            return self::ACTIVITY_IDLING;
        }

        return self::ACTIVITY_PARKED;
    }

    /**
     * Backwards-compatible alias returning the canonical vehicle activity status.
     */
    public function status(): string
    {
        return $this->activityStatus();
    }
}
