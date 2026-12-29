<?php

namespace App\Services;

use App\Models\Vehicle;
use App\Models\VehicleFuelSnapshot;
use App\Models\VehicleTrackerState;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * On-demand REST pulls against the self-hosted Traccar instance — used for
 * an admin "force refresh" or backfilling state outside the normal webhook
 * flow (see App\Jobs\ProcessTrackerTelemetry for the primary ingestion path).
 */
class FuelSnapshotService
{
    private const WAKE_WINDOW_MINUTES = 3;

    private const DEBOUNCE_SECONDS = 60;

    /**
     * Records ignition_on / ignition_off fuel snapshots from inbound telemetry.
     *
     * @param  array<string, mixed>  $rawAttributes  Position `attributes` from the raw Traccar packet
     */
    public function recordFromTelemetry(
        Vehicle $vehicle,
        VehicleTrackerState $currentState,
        ?VehicleTrackerState $previousState,
        array $rawAttributes = [],
    ): ?VehicleFuelSnapshot {
        // Skip EV vehicles — they have no liquid fuel tank
        if ($vehicle->engine_type === Vehicle::ENGINE_EV) {
            return null;
        }

        $prevIgnition = $previousState?->ignition_on;
        $currIgnition = $currentState->ignition_on;

        if ($currIgnition === null) {
            return null;
        }

        $recordedAt = $currentState->reported_at ?? now();
        $pendingKey = "fuel-snapshot:pending-on:{$vehicle->id}";

        $hasFreshFuel = array_key_exists('io84', $rawAttributes)
            || array_key_exists('fuel', $rawAttributes)
            || array_key_exists('io89', $rawAttributes)
            || array_key_exists('adc1', $rawAttributes);

        $fuelLitres = $hasFreshFuel ? $this->sanitizeLitres($currentState->fuel_level) : null;
        $fuelPercent = $hasFreshFuel ? $this->sanitizePercent($currentState->fuel_level_percent) : null;
        $hasValidFreshFuel = $fuelLitres !== null || ($fuelPercent !== null && $fuelPercent > 0);

        $odometerKm = $this->sanitizeOdometer($currentState->odometer ?? $currentState->obd_odometer);

        // 1. Ignition turned ON (or first state received with ignition ON)
        if ($currIgnition === true && $prevIgnition !== true) {
            if ($hasValidFreshFuel) {
                Cache::forget($pendingKey);

                return $this->storeSnapshot(
                    vehicle: $vehicle,
                    eventType: VehicleFuelSnapshot::EVENT_IGNITION_ON,
                    fuelLitres: $fuelLitres,
                    fuelPercent: $fuelPercent,
                    odometerKm: $odometerKm,
                    latitude: $currentState->latitude,
                    longitude: $currentState->longitude,
                    recordedAt: $recordedAt,
                    source: 'telemetry',
                );
            }

            // CAN bus may take 15-60s after key-on to emit io84/io89; capture next fresh reading
            Cache::put($pendingKey, [
                'recorded_at' => $recordedAt->toIso8601String(),
                'odometer_km' => $odometerKm,
                'latitude' => $currentState->latitude,
                'longitude' => $currentState->longitude,
            ], now()->addMinutes(self::WAKE_WINDOW_MINUTES));

            return null;
        }

        // 2. Complete a pending ignition_on capture once fresh CAN fuel arrives
        if ($currIgnition === true && $hasValidFreshFuel && Cache::has($pendingKey)) {
            $pending = Cache::pull($pendingKey);
            $anchorTime = isset($pending['recorded_at'])
                ? Carbon::parse($pending['recorded_at'])
                : $recordedAt;

            return $this->storeSnapshot(
                vehicle: $vehicle,
                eventType: VehicleFuelSnapshot::EVENT_IGNITION_ON,
                fuelLitres: $fuelLitres,
                fuelPercent: $fuelPercent,
                odometerKm: $odometerKm ?? ($pending['odometer_km'] ?? null),
                latitude: $currentState->latitude ?? ($pending['latitude'] ?? null),
                longitude: $currentState->longitude ?? ($pending['longitude'] ?? null),
                recordedAt: $anchorTime,
                source: 'telemetry',
            );
        }

        // 3. Ignition turned OFF — baseline for next ignition_on top-up / theft comparison
        if ($currIgnition === false && $prevIgnition === true) {
            Cache::forget($pendingKey);

            // Allow falling back to the last sticky reading if it is less than 10 minutes old
            $fallbackFresh = $previousState?->reported_at
                && $recordedAt->diffInMinutes($previousState->reported_at) <= 10;

            $offLitres = $fuelLitres ?? ($fallbackFresh ? $this->sanitizeLitres($currentState->fuel_level) : null);
            $offPercent = $fuelPercent ?? ($fallbackFresh ? $this->sanitizePercent($currentState->fuel_level_percent) : null);

            if ($offLitres === null && ($offPercent === null || $offPercent === 0)) {
                return null;
            }

            return $this->storeSnapshot(
                vehicle: $vehicle,
                eventType: VehicleFuelSnapshot::EVENT_IGNITION_OFF,
                fuelLitres: $offLitres,
                fuelPercent: $offPercent,
                odometerKm: $odometerKm,
                latitude: $currentState->latitude,
                longitude: $currentState->longitude,
                recordedAt: $recordedAt,
                source: 'telemetry',
            );
        }

        return null;
    }

    public function storeSnapshot(
        Vehicle $vehicle,
        string $eventType,
        ?float $fuelLitres,
        ?int $fuelPercent,
        ?float $odometerKm,
        mixed $latitude,
        mixed $longitude,
        Carbon|\Carbon\CarbonInterface $recordedAt,
        string $source = 'telemetry',
    ): ?VehicleFuelSnapshot {
        // Guard against rapid ignition bounce creating duplicate rows within 60 seconds
        $recentExists = VehicleFuelSnapshot::query()
            ->where('vehicle_id', $vehicle->id)
            ->where('event_type', $eventType)
            ->whereBetween('recorded_at', [
                $recordedAt->copy()->subSeconds(self::DEBOUNCE_SECONDS),
                $recordedAt->copy()->addSeconds(self::DEBOUNCE_SECONDS),
            ])
            ->exists();

        if ($recentExists) {
            return null;
        }

        $snapshot = VehicleFuelSnapshot::firstOrCreate(
            [
                'vehicle_id' => $vehicle->id,
                'event_type' => $eventType,
                'recorded_at' => $recordedAt,
            ],
            [
                'fuel_litres' => $fuelLitres,
                'fuel_percent' => $fuelPercent,
                'odometer_km' => $odometerKm,
                'latitude' => $latitude !== null ? (float) $latitude : null,
                'longitude' => $longitude !== null ? (float) $longitude : null,
                'source' => $source,
            ],
        );

        // Phase 3, Item 8 hook: compare $snapshot (ignition_on) vs previous ignition_off
        // to auto-log verified fuel top-ups (+threshold) or raise fuelTheft alerts (-threshold).

        return $snapshot;
    }

    protected function sanitizeLitres(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $litres = round((float) $value, 2);

        return ($litres > 0 && $litres <= 2000) ? $litres : null;
    }

    protected function sanitizePercent(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        $pct = (int) round((float) $value);

        return ($pct >= 0 && $pct <= 100) ? $pct : null;
    }

    protected function sanitizeOdometer(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $odo = round((float) $value, 2);

        return ($odo > 0 && $odo < 1_500_000) ? $odo : null;
    }
}
