<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\Geofence;
use App\Models\VehicleRoutePoint;
use App\Models\VehicleTrip;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlaybackController extends Controller
{
    use ResolvesCompany;
    //
    public function show(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $vehicle = $company->vehicles()
            ->findOrFail(
                $request->route('vehicle')
            );

        $trip = VehicleTrip::query()
            ->where('vehicle_id', $vehicle->id)
            ->findOrFail(
                $request->route('trip')
            );

        $points = VehicleRoutePoint::query()
            ->where('vehicle_trip_id', $trip->id)
            ->orderBy('fix_time')
            ->orderBy('traccar_position_id')
            ->get();

        $geofences = Geofence::query()
            ->where('company_id', $company->id)
            ->with(['vehicles' => fn ($query) => $query->select('vehicles.id')])
            ->orderBy('name')
            ->get()
            ->filter(fn (Geofence $geofence) => (bool) ($geofence->is_active ?? true))
            ->map(function (Geofence $geofence) use ($vehicle) {
                $assignedVehicle = $geofence->vehicles->firstWhere('id', $vehicle->id);

                return [
                    'id' => $geofence->id,
                    'name' => $geofence->name,
                    'shape' => $geofence->shape ?? 'polygon',
                    'centerLatitude' => $geofence->center_latitude !== null ? (float) $geofence->center_latitude : null,
                    'centerLongitude' => $geofence->center_longitude !== null ? (float) $geofence->center_longitude : null,
                    'radiusMeters' => $geofence->radius_meters !== null ? (float) $geofence->radius_meters : null,
                    'polygon' => $this->normalizeGeofencePolygon($geofence->polygon),
                    'color' => $geofence->color ?? '#2f6f4f',
                    'ruleType' => $assignedVehicle?->pivot?->rule_type ?? $geofence->rule_type ?? null,
                    'isAssignedToVehicle' => $assignedVehicle !== null,
                ];
            })
            ->values();

        return Inertia::render(
            'company/vehicles/trips/playback',
            [
                'vehicle' => [
                    'id' => $vehicle->id,
                    'name' => $vehicle->name,
                ],

                'trip' => [
                    'id' => $trip->id,

                    'startTime' => $trip->start_time?->toIso8601String(),
                    'endTime' => $trip->end_time?->toIso8601String(),

                    'distanceKm' => $trip->distance_km,
                    'durationSeconds' => $trip->duration_seconds,
                    'averageSpeed' => $trip->average_speed_km_per_hr,
                    'maxSpeed' => $trip->max_speed_km_per_hr,

                    'startAddress' => $trip->start_address,
                    'endAddress' => $trip->end_address,

                    'driverName' => $trip->driver_name,
                ],

                'routePoints' => $points->map(fn ($point) => [
                    'id' => $point->id,

                    'lat' => $point->latitude,
                    'lng' => $point->longitude,

                    'speed' => $point->speed_kmh,
                    'heading' => $point->course,

                    'fixTime' => $point->fix_time?->toIso8601String(),

                    'ignition' => $point->ignition,
                    'motion' => $point->motion,

                    'altitude' => $point->altitude,
                    'battery' => $point->battery,
                    'rssi' => $point->rssi,
                    'sat' => $point->sat,
                ]),

                'geofences' => $geofences,
            ]
        );
    }

    /**
     * @return array<int, array{0: float, 1: float}>|null
     */
    protected function normalizeGeofencePolygon(mixed $raw): ?array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        if (! is_array($raw) || count($raw) < 3) {
            return null;
        }

        $points = [];

        foreach ($raw as $point) {
            if (is_array($point) && isset($point[0], $point[1])) {
                $points[] = [(float) $point[0], (float) $point[1]];
            } elseif (is_array($point) && isset($point['lat'], $point['lng'])) {
                $points[] = [(float) $point['lat'], (float) $point['lng']];
            }
        }

        return count($points) >= 3 ? $points : null;
    }
}
