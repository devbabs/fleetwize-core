<?php

namespace App\Console\Commands;

use App\Models\Vehicle;
use App\Models\VehicleAssignment;
use App\Models\VehicleTrip;
use App\Services\Tracking\TraccarService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Traccar computes trip aggregates server-side (/api/reports/trips) — a
 * trip is only known once it's over, so unlike positions/events this has
 * to be pulled on an interval rather than pushed. Scheduled via
 * bootstrap/app.php's withSchedule().
 */
class BackFillTrips extends Command
{
    protected $signature = 'tracker:backfill-trips 
                            {--fresh : Truncate the vehicle_trips table before starting}
                            {--from=2026-09-01 : Start date for backfill}
                            {--vehicle= : Backfill for a single vehicle ID}';

    protected $description = 'Wipe and backfill vehicle trips day-by-day from Traccar up until today.';

    public function handle(TraccarService $traccar): int
    {
        // 1. Wipe existing trips if --fresh is provided
        if ($this->option('fresh')) {
            $this->warn('Truncating vehicle_trips table...');
            Schema::disableForeignKeyConstraints();
            DB::table('vehicle_trips')->truncate();
            Schema::enableForeignKeyConstraints();
            $this->info('vehicle_trips table cleared.');
        }

        $startDate = Carbon::parse($this->option('from'))->startOfDay();
        $today = now();

        $query = Vehicle::query()->whereNotNull('obd_device_imei');

        if ($vehicleId = $this->option('vehicle')) {
            $query->where('id', $vehicleId);
        }

        $vehicles = $query->get();

        $this->info("Starting backfill from {$startDate->toDateString()} to {$today->toDateString()}");
        $this->info("Vehicles to process: {$vehicles->count()}");

        foreach ($vehicles as $vehicle) {
            $this->line("--------------------------------------------------");
            $this->info("Processing Vehicle #{$vehicle->id}: {$vehicle->name} (IMEI: {$vehicle->obd_device_imei})");

            try {
                // $device = $traccar->findDeviceByImei((string) $vehicle->obd_device_imei);

                // if (! $device) {
                //     $this->warn("Device not found in Traccar for Vehicle #{$vehicle->id}. Skipping.");
                //     continue;
                // }

                // $deviceId = (int) $device['id'];
                $totalVehicleTrips = 0;

                // 2. Iterate Day by Day
                $currentDay = $startDate->copy();

                while ($currentDay->lte($today)) {
                    $dayStart = $currentDay->copy()->startOfDay();
                    // If it's today, only query up to the current minute
                    $dayEnd = $currentDay->isSameDay($today) ? $today->copy() : $currentDay->copy()->endOfDay();

                    $this->line("  -> Fetching {$dayStart->toDateString()} ({$dayStart->format('H:i')} - {$dayEnd->format('H:i')})...");

                    $trips = $traccar->tripsForDevice($vehicle->traccar_device_id, $dayStart, $dayEnd);

                    $trips = $this->mergeSplitTrips($trips);

                    $count = count($trips);
                    $totalVehicleTrips += $count;

                    if ($count > 0) {
                        // $this->saveTrips($vehicle->id, $vehicle->traccar_device_id, $trips, $traccar);
                        $this->saveTrips($vehicle,$trips,$traccar);
                        $this->line("     Saved {$count} trip(s).");
                    }

                    // Move to the next day
                    $currentDay->addDay();

                    // Optional 100ms throttle to prevent Traccar request flood
                    usleep(100000);
                }

                $this->info("Finished Vehicle #{$vehicle->id}. Total synced: {$totalVehicleTrips} trips.");

                $vehicle->update([
                    'last_trip_sync_at' => $today,
                ]);

            } catch (Throwable $e) {
                Log::warning("Failed backfilling for vehicle {$vehicle->id}.", ['error' => $e->getMessage()]);
                $this->error("Vehicle {$vehicle->id} failed: {$e->getMessage()}");
            }
        }

        $this->info('====================================');
        $this->info('Trip backfill completed successfully.');

        return self::SUCCESS;
    }

    // protected function saveTrips(int $vehicleId, int $deviceId, array $trips, TraccarService $traccar): void
    protected function saveTrips(Vehicle $vehicle, array $trips, TraccarService $traccar): void 
    {
        foreach ($trips as $trip) {
            if (! isset($trip['startTime'], $trip['endTime'])) {
                continue;
            }

            $startTime = Carbon::parse($trip['startTime']);
            $endTime = Carbon::parse($trip['endTime']);

            $companyUserId = $this->driverCompanyUserId(
                $vehicle,
                $startTime
            );

            $startAddress = $this->resolveTripAddress(
                $traccar,
                $trip['startAddress'] ?? null,
                isset($trip['startLat'])
                    ? (float) $trip['startLat']
                    : null,
                isset($trip['startLon'])
                    ? (float) $trip['startLon']
                    : null
            );

            $endAddress = $this->resolveTripAddress(
                $traccar,
                $trip['endAddress'] ?? null,
                isset($trip['endLat'])
                    ? (float) $trip['endLat']
                    : null,
                isset($trip['endLon'])
                    ? (float) $trip['endLon']
                    : null
            );

            VehicleTrip::query()->updateOrCreate(
                [
                    'vehicle_id' => $vehicle->id,
                    'start_time' => $startTime,
                ],
                [
                    'end_time' => $endTime,

                    'company_user_id' => $companyUserId,

                    'obd_device_id' => (string) $vehicle->traccar_device_id,

                    'distance_km' => $this->metersToKilometers(
                        $trip['distance'] ?? null
                    ),

                    'average_speed_km_per_hr' => $this->knotsToKmPerHour(
                        $trip['averageSpeed'] ?? null
                    ),

                    'max_speed_km_per_hr' => $this->knotsToKmPerHour(
                        $trip['maxSpeed'] ?? null
                    ),

                    'fuel_consumed' => $trip['spentFuel'] ?? null,

                    'trip_date' => $startTime->toDateString(),

                    'start_odometer' => $this->metersToKilometers(
                        $trip['startOdometer'] ?? null
                    ),

                    'end_odometer' => $this->metersToKilometers(
                        $trip['endOdometer'] ?? null
                    ),

                    'start_position_id' => $trip['startPositionId'] ?? null,
                    'end_position_id' => $trip['endPositionId'] ?? null,

                    'duration_seconds' => isset($trip['duration'])
                        ? (int) ($trip['duration'] / 1000)
                        : null,

                    'start_latitude' => $trip['startLat'] ?? null,
                    'start_longitude' => $trip['startLon'] ?? null,
                    'end_latitude' => $trip['endLat'] ?? null,
                    'end_longitude' => $trip['endLon'] ?? null,

                    'start_address' => $startAddress,
                    'end_address' => $endAddress,

                    'driver_unique_id' => $trip['driverUniqueId'] ?? null,
                    'driver_name' => $trip['driverName'] ?? null,
                ]
            );
        }
    }

    protected function mergeSplitTrips(array $trips, int $maxGapSeconds = 300): array
    {
        $valid = array_values(array_filter(
            $trips,
            fn ($t) => isset($t['startTime'], $t['endTime'])
        ));

        if (count($valid) <= 1) {
            return $valid;
        }

        usort($valid, fn ($a, $b) => strcmp((string) $a['startTime'], (string) $b['startTime']));

        $merged = [$valid[0]];

        for ($i = 1, $count = count($valid); $i < $count; $i++) {
            $current = $valid[$i];
            $lastIndex = count($merged) - 1;
            $previous = $merged[$lastIndex];

            $prevEnd = Carbon::parse($previous['endTime']);
            $currStart = Carbon::parse($current['startTime']);
            $gapSeconds = $prevEnd->diffInSeconds($currStart, false);

            if ($gapSeconds <= $maxGapSeconds) {
                $currEnd = Carbon::parse($current['endTime']);
                $prevStart = Carbon::parse($previous['startTime']);

                $totalDistance = (float) ($previous['distance'] ?? 0) + (float) ($current['distance'] ?? 0);
                $totalSpanMs = max(
                    (int) ($previous['duration'] ?? 0) + (int) ($current['duration'] ?? 0),
                    $prevStart->diffInMilliseconds($currEnd)
                );

                $avgSpeedKnots = $totalSpanMs > 0
                    ? (($totalDistance / ($totalSpanMs / 1000)) * 1.943844)
                    : (float) ($previous['averageSpeed'] ?? 0);

                $merged[$lastIndex] = array_merge($previous, [
                    'endTime' => $current['endTime'],
                    'distance' => $totalDistance,
                    'duration' => $totalSpanMs,
                    'averageSpeed' => round($avgSpeedKnots, 2),
                    'maxSpeed' => max((float) ($previous['maxSpeed'] ?? 0), (float) ($current['maxSpeed'] ?? 0)),
                    'spentFuel' => (float) ($previous['spentFuel'] ?? 0) + (float) ($current['spentFuel'] ?? 0),
                    'endOdometer' => $current['endOdometer'] ?? $previous['endOdometer'] ?? null,
                    'endPositionId' => $current['endPositionId'] ?? $previous['endPositionId'] ?? null,
                    'endLat' => $current['endLat'] ?? $previous['endLat'] ?? null,
                    'endLon' => $current['endLon'] ?? $previous['endLon'] ?? null,
                    'endAddress' => $current['endAddress'] ?? $previous['endAddress'] ?? null,
                ]);
            } else {
                $merged[] = $current;
            }
        }

        return $merged;
    }

    protected function resolveTripAddress(
        TraccarService $traccar,
        ?string $address,
        ?float $latitude,
        ?float $longitude
    ): ?string {
        if (! empty($address)) {
            return $address;
        }

        if ($latitude === null || $longitude === null) {
            return null;
        }

        $cacheKey = sprintf('geocode:%.4f:%.4f', $latitude, $longitude);

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        try {
            $resolved = $traccar->reverseGeocode($latitude, $longitude);

            if (! empty($resolved)) {
                Cache::put($cacheKey, $resolved, now()->addDays(30));
            }

            usleep(1_100_000);

            return $resolved;
        } catch (Throwable $e) {
            Log::warning('Failed to geocode trip address.', [
                'latitude' => $latitude,
                'longitude' => $longitude,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    protected function metersToKilometers(?float $meters): ?float
    {
        return $meters !== null ? round($meters / 1000, 2) : null;
    }

    protected function knotsToKmPerHour(?float $knots): ?float
    {
        return $knots !== null ? round($knots * 1.852, 2) : null;
    }

    protected function driverCompanyUserId(Vehicle $vehicle, Carbon $tripStart): ?int 
    {
        $assignment = VehicleAssignment::query()
            ->where('vehicle_id', $vehicle->id)
            // ->where('start_date', '<=', $tripStart->toDateString())
            // ->where(function ($query) use ($tripStart) {
            //     $query->whereNull('end_date')
            //         ->orWhere(
            //             'end_date',
            //             '>=',
            //             $tripStart->toDateString()
            //         );
            // })
            ->whereHas('companyUser', function ($query) {
                $query->where('role', 'driver');
            })
            ->latest('start_date')
            ->first();

        return $assignment?->company_user_id;
    }
}
