<?php

namespace App\Events;

use App\Models\Vehicle;
use App\Models\VehicleTrackerState;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Queue\SerializesModels;

/**
 * Broadcast the moment a tracker's position lands, so the Live Tracking
 * map, Vehicles list, and Vehicle detail page can all patch it in without
 * a refresh. Fires from inside ProcessTrackerTelemetry, which already runs
 * on a Horizon worker — ShouldBroadcastNow (not ShouldBroadcast) sends
 * inline instead of adding a second queue hop per tracker ping.
 */
class VehicleTrackerStateUpdated implements ShouldBroadcastNow
{
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        protected Vehicle $vehicle,
        protected VehicleTrackerState $trackerState,
    ) {}

    /**
     * @return array<int, Channel>
     */
    public function broadcastOn(): array
    {
        return [new PrivateChannel("company.{$this->vehicle->company_id}.vehicles")];
    }

    public function broadcastAs(): string
    {
        return 'vehicle.updated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->vehicle->id,
            'name' => $this->vehicle->name,
            'licensePlate' => $this->vehicle->license_plate,
            'category' => $this->vehicle->category,
            'isOnline' => $this->trackerState->isOnline(),
            'latitude' => $this->trackerState->latitude,
            'longitude' => $this->trackerState->longitude,
            'speed' => $this->trackerState->speed,
            'heading' => $this->trackerState->heading,
            'ignitionOn' => $this->trackerState->ignition_on,
            'fuelLevel' => $this->trackerState->fuel_level,
            'fuelLevelPercent' => $this->trackerState->fuel_level_percent,
            'fuelConsumed' => $this->trackerState->fuel_consumed,
            'batteryVoltage' => $this->trackerState->battery_voltage,
            'trackerBatteryVoltage' => $this->trackerState->tracker_battery_voltage,
            'reportedAt' => $this->trackerState->reported_at?->toIso8601String(),
            'engineRpm' => $this->trackerState->engine_rpm,
            'engineLoad' => $this->trackerState->engine_load,
            'coolantTemp' => $this->trackerState->coolant_temp,
            'obdSpeed' => $this->trackerState->obd_speed,
            'isMoving' => $this->trackerState->is_moving,
            'batteryLevel' => $this->trackerState->battery_level,
            'satelliteCount' => $this->trackerState->satellite_count,
            'signalStrength' => $this->trackerState->signal_strength,
            'engineHours' => $this->trackerState->engine_hours,
            'isBlocked' => $this->trackerState->is_blocked,
            'isCharging' => $this->trackerState->is_charging,
            'uniqueId' => $this->trackerState->unique_id,
            'deviceStatus' => $this->trackerState->device_status,
            'protocol' => $this->trackerState->protocol,
            'altitude' => $this->trackerState->altitude,
            'gpsValid' => $this->trackerState->gps_valid,
            'deviceTime' => $this->trackerState->device_time?->toIso8601String(),
            'serverTime' => $this->trackerState->server_time?->toIso8601String(),
            'odometer' => $this->trackerState->odometer,
            'obdOdometer' => $this->trackerState->obd_odometer,
            'totalDistance' => $this->trackerState->total_distance,
            'hardCorneringCount' => $this->trackerState->hard_cornering_count,
            'hardAccelerationCount' => $this->trackerState->hard_acceleration_count,
            'hardDecelerationCount' => $this->trackerState->hard_deceleration_count,
            'dtcCount' => $this->trackerState->dtc_count,
            'dtcCodes' => $this->trackerState->dtc_codes,
            'status' => $this->trackerState->activityStatus(),
            'trackerStatus' => $this->trackerState->trackerStatus(),
            'activityStatus' => $this->trackerState->activityStatus(),
        ];
    }
}
