<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\VehicleEvent;
use App\Models\VehicleFault;
use App\Models\VehicleServiceEntry;
use App\Models\VehicleTrackerState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $vehicles = $company->vehicles()
            ->with([
                'trackerState',
                'maintenanceSchedules' => fn ($query) => $query->where('active', true),
                'maintenanceRecords' => fn ($query) => $query->latest('maintained_at'),
            ])
            ->get();

        $vehicleIds = $vehicles->pluck('id');
        $totalVehicles = $vehicleIds->count();

        // Fleet live status counts
        $onlineCount = $vehicleIds->isEmpty() ? 0 : VehicleTrackerState::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('reported_at', '>=', now()->subMinutes(5))
            ->count();

        $movingCount = $vehicleIds->isEmpty() ? 0 : VehicleTrackerState::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('reported_at', '>=', now()->subMinutes(5))
            ->where('speed', '>', 5)
            ->count();

        $onlineIdleCount = max($onlineCount - $movingCount, 0);

        $idleCount = $vehicleIds->isEmpty() ? 0 : VehicleTrackerState::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('reported_at', '>=', now()->subHour())
            ->where('reported_at', '<', now()->subMinutes(5))
            ->count();

        $offlineCount = max($totalVehicles - $onlineCount - $idleCount, 0);

        // Routine telemetry events that should NOT count as actionable alerts
        $routineEventTypes = [
            'ignitionOn',
            'ignitionOff',
            'deviceMoving',
            'deviceStopped',
            'deviceOnline',
            'queuedCommandSent',
        ];

        $eventLabels = [
            'deviceOverspeed' => 'Overspeeding',
            'geofenceBreach' => 'Geofence Breach',
            'geofenceEnter' => 'Geofence Enter',
            'geofenceExit' => 'Geofence Exit',
            'maintenance' => 'Maintenance Due',
            'alarm' => 'Tracker Alarm',
        ];

        // 1. Open Alerts (OBD Faults + Non-routine Tracker Events)
        $openFaultsCount = $vehicleIds->isEmpty() ? 0 : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('cleared_at')
            ->count();

        $openEventsCount = $vehicleIds->isEmpty() ? 0 : VehicleEvent::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('acknowledged_at')
            ->whereNotIn('event_type', $routineEventTypes)
            ->count();

        $openAlertsCount = $openFaultsCount + $openEventsCount;

        $faultsTodayCount = $vehicleIds->isEmpty() ? 0 : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereDate('log_time', today())
            ->count();

        $eventsTodayCount = $vehicleIds->isEmpty() ? 0 : VehicleEvent::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNotIn('event_type', $routineEventTypes)
            ->whereDate('log_time', today())
            ->count();

        $alertsTodayCount = $faultsTodayCount + $eventsTodayCount;

        // 2. Upcoming & Overdue Maintenance (Dynamic Schedule Engine)
        $overdueServiceCount = 0;
        $dueSoonServiceCount = 0;

        foreach ($vehicles as $vehicle) {
            $currentOdometer = $vehicle->trackerState?->odometer ?? $vehicle->mileage;

            foreach ($vehicle->maintenanceSchedules as $schedule) {
                $latestRecord = $vehicle->maintenanceRecords
                    ->where('maintenance_schedule_id', $schedule->id)
                    ->sortByDesc('maintained_at')
                    ->first();

                $lastOdometer = $latestRecord?->odometer_km ?? $schedule->baseline_odometer_km;
                $lastMaintainedAt = $latestRecord?->maintained_at ?? $schedule->baseline_started_at;

                $remainingKm = null;
                if ($schedule->distance_interval_km !== null && $currentOdometer !== null && $lastOdometer !== null) {
                    $distanceSinceService = max(0, (int) round($currentOdometer - $lastOdometer));
                    $remainingKm = (int) ($schedule->distance_interval_km - $distanceSinceService);
                }

                $daysRemaining = null;
                if ($schedule->time_interval_days !== null && $lastMaintainedAt !== null) {
                    $nextServiceDate = $lastMaintainedAt->copy()->addDays($schedule->time_interval_days);
                    $daysRemaining = (int) now()->diffInDays($nextServiceDate, false);
                }

                $isOverdue = ($remainingKm !== null && $remainingKm <= 0)
                    || ($daysRemaining !== null && $daysRemaining <= 0);

                if ($isOverdue) {
                    $overdueServiceCount++;
                    continue;
                }

                $isDueSoon = ($remainingKm !== null && $remainingKm <= 500)
                    || ($daysRemaining !== null && $daysRemaining <= 14);

                if ($isDueSoon) {
                    $dueSoonServiceCount++;
                }
            }
        }

        $upcomingServiceTotal = $overdueServiceCount + $dueSoonServiceCount;

        // 3. Category Breakdown
        $categoryBreakdown = DB::table('vehicles')
            ->where('company_id', $company->id)
            ->whereNull('deleted_at')
            ->selectRaw('category, count(*) as count')
            ->groupBy('category')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => ['category' => $row->category, 'count' => (int) $row->count]);

        // 4. Alerts — Last 7 Days (Faults + Non-routine Events)
        $sevenDaysAgo = now()->subDays(6)->startOfDay();

        $faultsByDay = $vehicleIds->isEmpty() ? collect() : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('log_time', '>=', $sevenDaysAgo)
            ->whereNotNull('log_time')
            ->get(['log_time'])
            ->groupBy(fn (VehicleFault $f) => $f->log_time->format('Y-m-d'))
            ->map->count();

        $eventsByDay = $vehicleIds->isEmpty() ? collect() : VehicleEvent::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNotIn('event_type', $routineEventTypes)
            ->where('log_time', '>=', $sevenDaysAgo)
            ->whereNotNull('log_time')
            ->get(['log_time'])
            ->groupBy(fn (VehicleEvent $e) => $e->log_time->format('Y-m-d'))
            ->map->count();

        $faultsTrend = collect(range(6, 0))->map(function (int $daysAgo) use ($faultsByDay, $eventsByDay) {
            $date = now()->subDays($daysAgo);
            $key = $date->format('Y-m-d');

            return [
                'date' => $date->format('D'),
                'count' => (int) ($faultsByDay->get($key, 0) + $eventsByDay->get($key, 0)),
            ];
        });

        // 5. Active Alerts Feed (Top 6 merged Faults + Tracker Events)
        $recentFaults = $vehicleIds->isEmpty() ? collect() : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('cleared_at')
            ->with('vehicle:id,name,license_plate,make,model')
            ->latest('log_time')
            ->limit(6)
            ->get()
            ->map(fn (VehicleFault $fault) => [
                'id' => "fault-{$fault->id}",
                'vehicleId' => $fault->vehicle_id,
                'vehicle' => $fault->vehicle->license_plate ?? $fault->vehicle->name,
                'title' => $fault->obd_code ?? 'OBD Fault',
                'description' => $fault->meaning ?? 'Diagnostic fault reported.',
                'severity' => $fault->severity ?? 2,
                'logTime' => $fault->log_time?->toIso8601String(),
            ]);

        $recentEvents = $vehicleIds->isEmpty() ? collect() : VehicleEvent::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('acknowledged_at')
            ->whereNotIn('event_type', $routineEventTypes)
            ->with('vehicle:id,name,license_plate,make,model')
            ->latest('log_time')
            ->limit(6)
            ->get()
            ->map(function (VehicleEvent $event) use ($eventLabels) {
                $attrs = is_array($event->attributes) ? $event->attributes : [];
                $customMessage = ! empty($attrs['message']) ? $attrs['message'] : null;
                $alarmKey = $event->alarm ? ucfirst(preg_replace('/(?<!^)[A-Z]/', ' $0', $event->alarm)) : null;

                return [
                    'id' => "event-{$event->id}",
                    'vehicleId' => $event->vehicle_id,
                    'vehicle' => $event->vehicle->license_plate ?? $event->vehicle->name,
                    'title' => $alarmKey ?? ($eventLabels[$event->event_type] ?? $event->event_type),
                    'description' => $customMessage ?? ($eventLabels[$event->event_type] ?? 'Tracker alert triggered.'),
                    'severity' => $event->severity ?? (in_array($event->event_type, ['geofenceBreach', 'alarm']) ? 3 : 2),
                    'logTime' => $event->log_time?->toIso8601String(),
                ];
            });

        $activeAlerts = $recentFaults
            ->concat($recentEvents)
            ->sortByDesc('logTime')
            ->take(6)
            ->values();

        return Inertia::render('company/overview', [
            'stats' => [
                'totalVehicles' => $totalVehicles,
                'onlineNow' => $onlineCount,
                'movingNow' => $movingCount,
                'onlineIdleNow' => $onlineIdleCount,
                'idleNow' => $idleCount,
                'offlineNow' => $offlineCount,
                'openAlerts' => $openAlertsCount,
                'alertsToday' => $alertsTodayCount,
                'upcomingService' => $upcomingServiceTotal,
                'overdueService' => $overdueServiceCount,
                'dueSoonService' => $dueSoonServiceCount,
            ],
            'recentFaults' => $activeAlerts,
            'charts' => [
                'fleetStatus' => [
                    ['name' => 'Moving', 'value' => $movingCount],
                    ['name' => 'Online - Idle', 'value' => $onlineIdleCount],
                    ['name' => 'Idle', 'value' => $idleCount],
                    ['name' => 'Offline', 'value' => $offlineCount],
                ],
                'categoryBreakdown' => $categoryBreakdown,
                'faultsTrend' => $faultsTrend,
            ],
        ]);
    }
}
