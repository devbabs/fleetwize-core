<?php

namespace App\Services\Tracking;

use App\Models\Vehicle;
use App\Models\VehicleTrackerState;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * On-demand REST pulls against the self-hosted Traccar instance — used for
 * an admin "force refresh" or backfilling state outside the normal webhook
 * flow (see App\Jobs\ProcessTrackerTelemetry for the primary ingestion path).
 */
class TraccarService
{
    public function __construct(
        protected ?string $baseUrl = null,
        protected ?string $username = null,
        protected ?string $password = null,
    ) {
        $this->baseUrl ??= config('fleetwize.traccar.base_url');
        $this->username ??= config('fleetwize.traccar.username');
        $this->password ??= config('fleetwize.traccar.password');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findDeviceByImei(string $imei): ?array
    {
        // Traccar's `uniqueId` filter and `all=true` don't combine correctly
        // for devices with no owning user (e.g. auto-registered via
        // database.registerUnknown), silently returning an empty result.
        // Fetching everything and filtering here avoids that.
        $devices = $this->client()
            ->get('/api/devices', ['all' => 'true'])
            ->throw()
            ->json();

        return collect($devices)->firstWhere('uniqueId', $imei);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestPosition(int $deviceId): ?array
    {
        $positions = $this->client()
            ->get('/api/positions', ['all' => 'true'])
            ->throw()
            ->json();

        return collect($positions)->firstWhere('deviceId', $deviceId);
    }

    /**
     * Pull the vehicle's current device + position from Traccar right now
     * and upsert its VehicleTrackerState, independent of the webhook flow.
     */
    public function refreshVehicleState(Vehicle $vehicle): ?VehicleTrackerState
    {
        if (! $vehicle->obd_device_imei) {
            return null;
        }

        $device = $this->findDeviceByImei($vehicle->obd_device_imei);

        if (! $device) {
            return null;
        }

        $position = $this->latestPosition((int) $device['id']);

        if (! $position) {
            return null;
        }

        $existingState = $vehicle->trackerState()->first();
        $normalized = TraccarPayloadNormalizer::normalize($position, $device);

        if ($existingState) {
            $stickyColumns = [
                'ignition_on',
                'odometer',
                'obd_odometer',
                'total_distance',
                'fuel_level',
                'fuel_level_percent',
                'fuel_consumed',
                'engine_hours',
                'battery_voltage',
                'tracker_battery_voltage',
                'coolant_temp',
                'satellite_count',
                'signal_strength',
            ];

            foreach ($stickyColumns as $column) {
                if (($normalized[$column] ?? null) === null && $existingState->{$column} !== null) {
                    $normalized[$column] = $existingState->{$column};
                }
            }
        }

        $trackerState = VehicleTrackerState::query()->updateOrCreate(
            ['vehicle_id' => $vehicle->id],
            $normalized,
        );

        $detectedOdometer = $trackerState->odometer ?? $trackerState->obd_odometer;

        if (
            ($vehicle->mileage === null || (int) $vehicle->mileage === 0)
            && $detectedOdometer !== null
            && $detectedOdometer > 0
            && $detectedOdometer < 1_500_000
        ) {
            $vehicle->forceFill([
                'mileage' => (int) round($detectedOdometer),
            ])->saveQuietly();
        }

        return $trackerState;
    }

    /**
     * Traccar's own pre-computed trip aggregates for a device over a window
     * — reused rather than building our own trip-boundary detection from
     * the raw position stream. Note: if this ever comes back empty for a
     * device with no owning Traccar user (the same gotcha findDeviceByImei/
     * latestPosition had), try adding ['all' => 'true'] here too — untested,
     * since /api/reports/trips takes a required deviceId and may authorize
     * differently than the list endpoints did.
     *
     * @return array<int, array<string, mixed>>
     */
    public function tripsForDevice(int $deviceId, CarbonInterface $from, CarbonInterface $to): array
    {
        return $this->client()
            ->get('/api/reports/trips', [
                'deviceId' => $deviceId,
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ])
            ->throw()
            ->json() ?? [];
    }

    /**
     * Resolve coordinates to a human-readable address using Traccar's
     * geocoding endpoint.
     */
    public function reverseGeocode(float $lat, float $lon): ?string
    {
        $key = sprintf('geocode:%.4f:%.4f', $lat, $lon);

        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $address = $this->geocode($lat, $lon);

        if (is_string($address) && $address !== '') {
            Cache::put($key, $address, now()->addDays(30));
        }

        return $address;
    }

    /**
     * Resolve coordinates to a human-readable address using Traccar's
     * geocoding endpoint, with a broader area-level fallback on 204.
     */
    /**
     * Resolve coordinates to a human-readable address using Traccar's
     * geocoding endpoint, with a direct Nominatim fallback.
     */
    public function geocode(float $latitude, float $longitude): ?string
    {
        try {
            $response = Http::baseUrl((string) $this->baseUrl)
                ->withBasicAuth((string) $this->username, (string) $this->password)
                ->accept('text/plain, */*')
                ->timeout(8)
                ->get('/api/server/geocode', [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                ]);

            if ($response->status() === 200) {
                $address = trim($response->body(), " \t\n\r\0\x0B\"");

                if ($address !== '') {
                    return $address;
                }
            }
        } catch (\Throwable) {
            // Fall through to direct Nominatim lookup
        }

        foreach ([18, 14] as $zoom) {
            try {
                $fallback = Http::withHeaders([
                    'User-Agent' => 'FleetwizeEnterprise/1.0 (ops@fleetwize.io)',
                    'Accept' => 'application/json',
                ])
                    ->timeout(8)
                    ->get('https://nominatim.openstreetmap.org/reverse', [
                        'format' => 'jsonv2',
                        'lat' => $latitude,
                        'lon' => $longitude,
                        'zoom' => $zoom,
                    ]);

                if ($fallback->successful()) {
                    $displayName = trim((string) $fallback->json('display_name', ''));

                    if ($displayName !== '') {
                        return $displayName;
                    }
                }
            } catch (\Throwable) {
                // Retry at broader zoom level
            }
        }

        return null;
    }
    /**
     * Devices auto-registered via Traccar's database.registerUnknown have no
     * owner, and stay invisible on the map/API to any user (including
     * admins, without `all=true`) until explicitly linked. Called once per
     * device by ProcessTrackerTelemetry the first time it's seen.
     */
    public function linkDeviceToUser(int $deviceId): void
    {
        $this->client()
            ->post('/api/permissions', [
                'userId' => config('fleetwize.traccar.owner_user_id'),
                'deviceId' => $deviceId,
            ])
            ->throw();
    }

    /**
     * @return array<string, mixed>
     */
    public function createGeofence(string $name, string $area): array
    {
        return $this->client()
            ->post('/api/geofences', ['name' => $name, 'area' => $area])
            ->throw()
            ->json();
    }

    public function updateGeofence(int $traccarGeofenceId, string $name, string $area): void
    {
        $this->client()
            ->put("/api/geofences/{$traccarGeofenceId}", [
                'id' => $traccarGeofenceId,
                'name' => $name,
                'area' => $area,
            ])
            ->throw();
    }

    public function deleteGeofence(int $traccarGeofenceId): void
    {
        $this->client()
            ->delete("/api/geofences/{$traccarGeofenceId}")
            ->throw();
    }

    /**
     * Same shape as linkDeviceToUser() — Traccar's /api/permissions handles
     * every kind of ownership link (user-device, device-geofence, etc.)
     * through the same endpoint, keyed by whichever pair of ids is present.
     */
    public function linkGeofenceToDevice(int $geofenceId, int $deviceId): void
    {
        $this->client()
            ->post('/api/permissions', [
                'deviceId' => $deviceId,
                'geofenceId' => $geofenceId,
            ])
            ->throw();
    }

    public function unlinkGeofenceFromDevice(int $geofenceId, int $deviceId): void
    {
        $this->client()
            ->delete('/api/permissions', [
                'deviceId' => $deviceId,
                'geofenceId' => $geofenceId,
            ])
            ->throw();
    }

    protected function client(): PendingRequest
    {
        return Http::baseUrl((string) $this->baseUrl)
            ->withBasicAuth((string) $this->username, (string) $this->password)
            ->acceptJson();
    }

    public function routeReport(
        int $deviceId,
        CarbonInterface $from,
        CarbonInterface $to
    ): array {
        return $this->client()
            ->get('/api/reports/route', [
                'deviceId' => $deviceId,
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ])
            ->throw()
            ->json();
    }


    public function eventReport(int $deviceId, Carbon $from, Carbon $to): array 
    {
        return $this->client()
            ->get('/api/reports/events', [
                'deviceId' => $deviceId,
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ])
            ->throw()
            ->json();
    }

    public function sendCommand(int $deviceId, string $commandData = '', string $type = 'custom'): array
    {
        $payload = [
            'deviceId' => $deviceId,
            'type' => $type,
            'textChannel' => false,
        ];

        if ($type === 'custom') {
            $payload['attributes'] = ['data' => $commandData];
        }

        return $this->client()
            ->post('/api/commands/send', $payload)
            ->throw()
            ->json() ?? [];
    }
}
