<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\VehicleAlarm;
use App\Models\VehicleEvent;
use App\Services\SystemLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AlarmController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $vehicles = $company->vehicles()
            ->select('id', 'license_plate')
            ->orderBy('license_plate')
            ->get();

        $vehicleIds = $vehicles->pluck('id');

        $eventTypes = VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNotNull('alarm_type')
            ->distinct()
            ->orderBy('alarm_type')
            ->pluck('alarm_type');

        $events = VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->with('vehicle:id,license_plate,make,model')
            ->when(
                $request->filled('vehicle_id'),
                fn ($query) => $query->where('vehicle_id', $request->vehicle_id)
            )
            ->when(
                $request->filled('event_type'),
                fn ($query) => $query->where('alarm_type', $request->event_type)
            )
            ->latest('gps_time')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (VehicleAlarm $alarm) => [
                'id' => $alarm->id,
                'vehicle' => $alarm->vehicle?->license_plate ?? '—',
                'vehicleId' => $alarm->vehicle_id,
                'eventType' => $alarm->alarm_type,
                // Keep hardware sub-type only when alarm_type === 'alarm' so geofence
                // descriptions render in the Details column instead of raw alarm_type
                'alarm' => $alarm->alarm_type === 'alarm' ? $alarm->alarm_description : null,
                'severity' => $alarm->severity(),
                'isBreach' => $alarm->isBreach(),
                'logTime' => $alarm->gps_time?->toIso8601String() ?? $alarm->created_at?->toIso8601String(),
                'acknowledgedAt' => $alarm->acknowledged_at?->toIso8601String(),
                'attributes' => [
                    'message' => $alarm->alarm_description ?? $alarm->description,
                ],
            ]);

        return Inertia::render('company/alarms/index', [
            'events' => $events,
            'vehicles' => $vehicles,
            'eventTypes' => $eventTypes,
            'filters' => [
                'vehicle_id' => $request->vehicle_id,
                'event_type' => $request->event_type,
            ],
        ]);
    }

    public function clear(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $vehicleIds = $company->vehicles()->pluck('id');

        $alarm = VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->findOrFail((string) $request->route('fault'));

        $alarm->acknowledged_at = now();
        $alarm->save();

        $systemLog->log(
            event: 'alarm.acknowledged',
            description: "Acknowledged {$alarm->alarm_type} for vehicle ID {$alarm->vehicle_id}: {$alarm->alarm_description}",
            subject: $alarm,
            metadata: [
                'alarm_id' => $alarm->id,
                'alarm_type' => $alarm->alarm_type,
                'vehicle_id' => $alarm->vehicle_id,
                'geofence_id' => $alarm->geofence_id,
                'gps_time' => $alarm->gps_time?->toIso8601String(),
            ],
            company: $company,
            request: $request,
        );

        return back();
    }
}
