<?php

namespace App\Console\Commands;

use App\Models\Vehicle;
use App\Models\VehicleFuelSnapshot;
use App\Models\VehicleRoutePoint;
use App\Services\FuelSnapshotService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class BackfillFuelSnapshots extends Command
{
    protected $signature = 'fuel:backfill-snapshots
                            {--vehicle= : Specific vehicle ID to backfill}
                            {--days=90 : Number of days of history to scan}
                            {--fresh : Delete existing backfill-sourced snapshots before re-running}';

    protected $description = 'Extract ignition-on and ignition-off fuel level snapshots from vehicle_route_points';

    public function handle(FuelSnapshotService $snapshotService): int
    {
        $days = max(1, (int) $this->option('days'));
        $vehicleId = $this->option('vehicle') ? (int) $this->option('vehicle') : null;
        $since = now()->subDays($days)->startOfDay();

        $vehicles = Vehicle::query()
            ->where(function ($q) {
                $q->whereNull('engine_type')
                    ->orWhere('engine_type', '!=', Vehicle::ENGINE_EV);
            })
            ->when($vehicleId, fn ($q) => $q->where('id', $vehicleId))
            ->orderBy('id')
            ->get(['id', 'license_plate', 'engine_type']);

        if ($vehicles->isEmpty()) {
            $this->warn('No eligible non-EV vehicles found.');

            return self::SUCCESS;
        }

        if ($this->option('fresh')) {
            $deleted = VehicleFuelSnapshot::query()
                ->whereIn('vehicle_id', $vehicles->pluck('id'))
                ->where('source', 'backfill')
                ->where('recorded_at', '>=', $since)
                ->delete();

            $this->info("Cleared {$deleted} existing backfill snapshot(s).");
        }

        $totalCreated = 0;

        foreach ($vehicles as $vehicle) {
            $createdForVehicle = 0;

            $prevIgnition = null;
            $prevTripId = null;
            $prevTime = null;
            $waitingForFuelOn = false;
            $lastFuelPoint = null;
            $lastOffEmittedForTripId = null;

            $points = VehicleRoutePoint::query()
                ->where('vehicle_id', $vehicle->id)
                ->whereNotNull('fix_time')
                ->where('fix_time', '>=', $since)
                ->orderBy('fix_time')
                ->orderBy('id')
                ->lazy(500);

            foreach ($points as $point) {
                $rawAttr = is_array($point->raw_payload)
                    ? ($point->raw_payload['attributes'] ?? [])
                    : [];

                $fixTime = $point->fix_time instanceof Carbon
                    ? $point->fix_time
                    : Carbon::parse($point->fix_time);

                $ignition = $point->ignition !== null
                    ? (bool) $point->ignition
                    : (isset($rawAttr['ignition']) ? (bool) $rawAttr['ignition'] : null);

                $speed = max(
                    (float) ($point->speed_kmh ?? 0),
                    isset($rawAttr['io81']) ? (float) $rawAttr['io81'] : (float) ($point->obd_speed_kmh ?? 0)
                );
                $motion = (bool) ($point->motion ?? $rawAttr['motion'] ?? false);
                $power = isset($rawAttr['power']) ? (float) $rawAttr['power'] : ($point->power !== null ? (float) $point->power : null);

                // Guard against false ignition=true on resting battery (< 12.95V) when stationary
                if ($ignition === true && $speed <= 2.0 && ! $motion && $power !== null && $power > 6.0 && $power < 12.95) {
                    $ignition = false;
                }

                $fuelLitres = $this->extractLitres($point, $rawAttr);
                $fuelPercent = $this->extractPercent($point, $rawAttr);
                $hasValidFuel = $fuelLitres !== null || ($fuelPercent !== null && $fuelPercent > 0);

                $odoKm = $this->extractOdometerKm($point, $rawAttr);

                $tripId = $point->vehicle_trip_id;
                $tripChanged = $tripId !== null && $tripId !== $prevTripId;
                $gapSeconds = $prevTime ? max(0, $fixTime->getTimestamp() - $prevTime->getTimestamp()) : 0;

                // Emit ignition_off at the end of the previous trip when a distinct new trip begins
                if ($tripChanged && $prevTripId !== null && $gapSeconds >= 120) {
                    if ($lastFuelPoint !== null && $lastOffEmittedForTripId !== $prevTripId) {
                        $savedOff = $snapshotService->storeSnapshot(
                            vehicle: $vehicle,
                            eventType: VehicleFuelSnapshot::EVENT_IGNITION_OFF,
                            fuelLitres: $lastFuelPoint['litres'],
                            fuelPercent: $lastFuelPoint['percent'],
                            odometerKm: $lastFuelPoint['odo'],
                            latitude: $lastFuelPoint['lat'],
                            longitude: $lastFuelPoint['lng'],
                            recordedAt: $lastFuelPoint['time'],
                            source: 'backfill',
                        );
                        if ($savedOff?->wasRecentlyCreated) {
                            $createdForVehicle++;
                        }
                        $lastOffEmittedForTripId = $prevTripId;
                    }

                    $waitingForFuelOn = true;
                } elseif ($prevTime === null) {
                    $waitingForFuelOn = true;
                }

                // Explicit ignition false -> true transition
                if ($ignition === true && $prevIgnition === false) {
                    $waitingForFuelOn = true;
                }

                // Capture ignition_on on the first valid fuel reading after key-on / trip start
                if ($waitingForFuelOn && $ignition !== false && $hasValidFuel) {
                    $savedOn = $snapshotService->storeSnapshot(
                        vehicle: $vehicle,
                        eventType: VehicleFuelSnapshot::EVENT_IGNITION_ON,
                        fuelLitres: $fuelLitres,
                        fuelPercent: $fuelPercent,
                        odometerKm: $odoKm,
                        latitude: $point->latitude,
                        longitude: $point->longitude,
                        recordedAt: $fixTime,
                        source: 'backfill',
                    );
                    if ($savedOn?->wasRecentlyCreated) {
                        $createdForVehicle++;
                    }
                    $waitingForFuelOn = false;
                }

                // Explicit ignition true -> false transition
                if ($ignition === false && $prevIgnition === true) {
                    $offData = $hasValidFuel
                        ? [
                            'litres' => $fuelLitres,
                            'percent' => $fuelPercent,
                            'odo' => $odoKm,
                            'lat' => $point->latitude,
                            'lng' => $point->longitude,
                            'time' => $fixTime,
                        ]
                        : ($lastFuelPoint && $fixTime->diffInMinutes($lastFuelPoint['time']) <= 10 ? $lastFuelPoint : null);

                    if ($offData !== null) {
                        $savedOff = $snapshotService->storeSnapshot(
                            vehicle: $vehicle,
                            eventType: VehicleFuelSnapshot::EVENT_IGNITION_OFF,
                            fuelLitres: $offData['litres'],
                            fuelPercent: $offData['percent'],
                            odometerKm: $offData['odo'],
                            latitude: $offData['lat'],
                            longitude: $offData['lng'],
                            recordedAt: $offData['time'],
                            source: 'backfill',
                        );
                        if ($savedOff?->wasRecentlyCreated) {
                            $createdForVehicle++;
                        }
                        if ($tripId !== null) {
                            $lastOffEmittedForTripId = $tripId;
                        }
                    }

                    $waitingForFuelOn = false;
                }

                if ($hasValidFuel) {
                    $lastFuelPoint = [
                        'litres' => $fuelLitres,
                        'percent' => $fuelPercent,
                        'odo' => $odoKm,
                        'lat' => $point->latitude,
                        'lng' => $point->longitude,
                        'time' => $fixTime,
                    ];
                }

                if ($ignition !== null) {
                    $prevIgnition = $ignition;
                }
                if ($tripId !== null) {
                    $prevTripId = $tripId;
                }
                $prevTime = $fixTime;
            }

            // Close out the final trip with an ignition_off baseline snapshot
            if ($lastFuelPoint !== null && $prevTripId !== null && $lastOffEmittedForTripId !== $prevTripId) {
                $savedOff = $snapshotService->storeSnapshot(
                    vehicle: $vehicle,
                    eventType: VehicleFuelSnapshot::EVENT_IGNITION_OFF,
                    fuelLitres: $lastFuelPoint['litres'],
                    fuelPercent: $lastFuelPoint['percent'],
                    odometerKm: $lastFuelPoint['odo'],
                    latitude: $lastFuelPoint['lat'],
                    longitude: $lastFuelPoint['lng'],
                    recordedAt: $lastFuelPoint['time'],
                    source: 'backfill',
                );
                if ($savedOff?->wasRecentlyCreated) {
                    $createdForVehicle++;
                }
            }

            $totalCreated += $createdForVehicle;
            $label = $vehicle->license_plate ?? "Vehicle #{$vehicle->id}";
            $this->line("{$label}: {$createdForVehicle} snapshot(s) created.");
        }

        $this->info("Backfill complete. Total new snapshots: {$totalCreated}");

        return self::SUCCESS;
    }

    /** @param array<string, mixed> $rawAttr */
    protected function extractLitres(VehicleRoutePoint $point, array $rawAttr): ?float
    {
        $val = $point->fuel !== null && (float) $point->fuel > 0
            ? (float) $point->fuel
            : (isset($rawAttr['io84']) ? ((float) $rawAttr['io84']) * 0.1 : null);

        if ($val === null || $val <= 0 || $val > 2000) {
            return null;
        }

        return round($val, 2);
    }

    /** @param array<string, mixed> $rawAttr */
    protected function extractPercent(VehicleRoutePoint $point, array $rawAttr): ?int
    {
        $raw = $rawAttr['io89'] ?? $point->getAttribute('fuel_level_percent');

        if ($raw === null) {
            return null;
        }

        $pct = (int) round((float) $raw);

        return ($pct >= 0 && $pct <= 100) ? $pct : null;
    }

    /** @param array<string, mixed> $rawAttr */
    protected function extractOdometerKm(VehicleRoutePoint $point, array $rawAttr): ?float
    {
        $odo = $point->obd_odometer ?? $point->odometer;

        if ($odo === null && isset($rawAttr['io87'])) {
            $odo = ((float) $rawAttr['io87']) / 1000.0;
        }

        if ($odo === null) {
            return null;
        }

        $odo = round((float) $odo, 2);

        return ($odo > 0 && $odo < 1_500_000) ? $odo : null;
    }
}