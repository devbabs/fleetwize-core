<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\VehicleAlarm;
use App\Models\VehicleEvent;
use App\Services\SystemLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class AlarmController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $validated = $request->validate([
            'vehicle_id' => ['nullable', 'integer'],
            'event_type' => ['nullable', 'string', 'max:100'],
            'priority' => ['nullable', Rule::in(['all', 'crucial', 'critical', 'warning', 'info'])],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date'],
        ]);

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

        $criticalTypes = [
            'geofenceBreach',
            'deviceOverspeed',
            'overspeed',
            'powerCut',
            'powerOff',
            'accident',
            'crash',
            'highCoolantTemp',
            'fault',
            'sos',
            'tow',
            'movement',
            'removing',
            'tampering',
            'jamming',
            'gpsAntennaCut',
            'alarm',
            'maintenanceOverdue',
            'documentExpired',
        ];

        $warningTypes = [
            'geofenceExit',
            'lowBattery',
            'lowPower',
            'hardBraking',
            'hardAcceleration',
            'hardCornering',
            'vibration',
            'maintenance',
            'maintenanceDueSoon',
            'documentExpiringSoon',
            'idle',
        ];

        // Mutually exclusive: single event_type takes precedence if both query params are present
        $activeEventType = ! empty($validated['event_type']) ? $validated['event_type'] : null;
        $activePriority = $activeEventType === null
            && ! empty($validated['priority'])
            && $validated['priority'] !== 'all'
                ? $validated['priority']
                : null;

        $dateFrom = $validated['date_from'] ?? null;
        $dateTo = $validated['date_to'] ?? null;

        $events = VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->with('vehicle:id,license_plate,make,model')
            ->when(
                ! empty($validated['vehicle_id']),
                fn ($query) => $query->where('vehicle_id', $validated['vehicle_id'])
            )
            ->when(
                $activeEventType !== null,
                fn ($query) => $query->where('alarm_type', $activeEventType)
            )
            ->when(
                $activePriority === 'critical',
                fn ($query) => $query->whereIn('alarm_type', $criticalTypes)
            )
            ->when(
                $activePriority === 'warning',
                fn ($query) => $query->whereIn('alarm_type', $warningTypes)
            )
            ->when(
                $activePriority === 'crucial',
                fn ($query) => $query->whereIn('alarm_type', array_merge($criticalTypes, $warningTypes))
            )
            ->when(
                $activePriority === 'info',
                fn ($query) => $query->whereNotIn('alarm_type', array_merge($criticalTypes, $warningTypes))
            )
            ->when($dateFrom !== null, function ($query) use ($dateFrom) {
                $start = Carbon::parse($dateFrom)->startOfDay();

                $query->where(function ($q) use ($start) {
                    $q->where('gps_time', '>=', $start)
                        ->orWhere(function ($sub) use ($start) {
                            $sub->whereNull('gps_time')
                                ->where('created_at', '>=', $start);
                        });
                });
            })
            ->when($dateTo !== null, function ($query) use ($dateTo) {
                $end = Carbon::parse($dateTo)->endOfDay();

                $query->where(function ($q) use ($end) {
                    $q->where('gps_time', '<=', $end)
                        ->orWhere(function ($sub) use ($end) {
                            $sub->whereNull('gps_time')
                                ->where('created_at', '<=', $end);
                        });
                });
            })
            ->latest('gps_time')
            ->latest('id')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (VehicleAlarm $alarm) => [
                'id' => $alarm->id,
                'vehicle' => $alarm->vehicle?->license_plate ?? '—',
                'vehicleId' => $alarm->vehicle_id,
                'eventType' => $alarm->alarm_type,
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
                'vehicle_id' => $validated['vehicle_id'] ?? null,
                'event_type' => $activeEventType,
                'priority' => $activePriority,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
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
