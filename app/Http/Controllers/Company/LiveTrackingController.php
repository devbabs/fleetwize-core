<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LiveTrackingController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        return Inertia::render('company/live-tracking/index', [
            'vehicles' => $this->positions($request)->getData(true)['vehicles'],
        ]);
    }

    /**
     * Polled by the map view every few seconds for fresh positions —
     * matches the mobile app's existing polling pattern (no websockets yet).
     */
    public function positions(Request $request): JsonResponse
        {
            $company = $this->currentCompany($request);

            $vehicles = $company->vehicles()
                ->with('trackerState')
                ->get()
                ->map(function ($vehicle) {
                    $state = $vehicle->trackerState;

                    return [
                        'id' => $vehicle->id,
                        'name' => $vehicle->name,
                        'licensePlate' => $vehicle->license_plate,
                        'category' => $vehicle->category,
                        'lifecycleStatus' => $vehicle->status ?? \App\Models\Vehicle::STATUS_ACTIVE,
                        'isOnline' => $state?->isOnline() ?? false,
                        'trackerStatus' => $state?->trackerStatus() ?? 'offline',
                        'activityStatus' => $state?->activityStatus() ?? 'offline',
                        'status' => $state?->activityStatus() ?? 'offline',
                        'latitude' => $state?->latitude !== null ? (float) $state->latitude : null,
                        'longitude' => $state?->longitude !== null ? (float) $state->longitude : null,
                        'speed' => $state?->speed !== null ? (float) $state->speed : null,
                        'heading' => $state?->heading !== null ? (float) $state->heading : null,
                        'ignitionOn' => $state?->ignition_on,
                        'fuelLevel' => $state?->fuel_level,
                        'reportedAt' => $state?->reported_at?->toIso8601String(),
                        'engineRpm' => $state?->engine_rpm,
                        'engineLoad' => $state?->engine_load,
                        'obdSpeed' => $state?->obd_speed,
                        'isMoving' => $state?->is_moving,
                        'batteryLevel' => $state?->battery_level,
                        'satelliteCount' => $state?->satellite_count,
                        'signalStrength' => $state?->signal_strength,
                        'engineHours' => $state?->engine_hours,
                        'isBlocked' => $state?->is_blocked,
                        'isCharging' => $state?->is_charging,
                    ];
                })
                ->filter(fn (array $vehicle) => $vehicle['latitude'] !== null && $vehicle['longitude'] !== null)
                ->values();

            return response()->json(['vehicles' => $vehicles]);
        }
    }
