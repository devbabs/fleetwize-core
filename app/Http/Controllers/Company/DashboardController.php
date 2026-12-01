<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\VehicleAlarm;
use App\Models\VehicleEvent;
use App\Models\VehicleFault;
use App\Models\VehicleServiceEntry;
use App\Models\VehicleTrackerState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

        // Routine telemetry states excluded from actionable alerts (matches VehicleController@show)
        $routineAlarmTypes = [
            'ignitionOn',
            'ignitionOff',
            'deviceMoving',
            'deviceStopped',
            'deviceOnline',
            'deviceOffline',
            'commandResult',
            'queuedCommandSent',
        ];

        $highSeverityTypes = [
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
        ];

        $alarmLabels = [
            'deviceOverspeed' => 'Overspeeding',
            'overspeed' => 'Overspeeding',
            'geofenceBreach' => 'Geofence Breach',
            'geofenceEnter' => 'Geofence Enter',
            'geofenceExit' => 'Geofence Exit',
            'powerCut' => 'Power Cut',
            'powerOff' => 'Power Off',
            'lowBattery' => 'Low Battery',
            'lowPower' => 'Low Power',
            'hardBraking' => 'Harsh Braking',
            'hardAcceleration' => 'Harsh Acceleration',
            'hardCornering' => 'Harsh Cornering',
            'vibration' => 'Vibration Alert',
            'tow' => 'Tow Alert',
            'sos' => 'SOS Alert',
            'accident' => 'Accident Alert',
            'crash' => 'Crash Alert',
            'highCoolantTemp' => 'High Coolant Temp',
            'maintenance' => 'Maintenance Due',
            'idle' => 'Excessive Idling',
            'alarm' => 'Tracker Alarm',
        ];

        $hasAckAt = Schema::hasColumn('vehicle_alarms', 'acknowledged_at');
        $hasClearedAt = Schema::hasColumn('vehicle_alarms', 'cleared_at');
        $hasAckBool = Schema::hasColumn('vehicle_alarms', 'acknowledged');

        $openAlarmsQuery = fn () => VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNotIn('alarm_type', $routineAlarmTypes)
            ->when($hasAckAt, fn ($q) => $q->whereNull('acknowledged_at'))
            ->when(! $hasAckAt && $hasClearedAt, fn ($q) => $q->whereNull('cleared_at'))
            ->when(! $hasAckAt && ! $hasClearedAt && $hasAckBool, fn ($q) => $q->where('acknowledged', false));

        // 1. Open Alerts (Unresolved OBD Faults + Open Tracker Alarms)
        $openFaultsCount = $vehicleIds->isEmpty() ? 0 : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('cleared_at')
            ->count();

        $openAlarmsCount = $vehicleIds->isEmpty() ? 0 : $openAlarmsQuery()->count();
        $openAlertsCount = $openFaultsCount + $openAlarmsCount;

        $faultsTodayCount = $vehicleIds->isEmpty() ? 0 : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereDate('log_time', today())
            ->count();

        $alarmsTodayCount = $vehicleIds->isEmpty() ? 0 : VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNotIn('alarm_type', $routineAlarmTypes)
            ->whereDate('gps_time', today())
            ->count();

        $alertsTodayCount = $faultsTodayCount + $alarmsTodayCount;

        // 2. Upcoming & Overdue Service (Dynamic Schedule Evaluation)
        $overdueServiceCount = 0;
        $dueSoonServiceCount = 0;

        foreach ($vehicles as $vehicle) {
            $rawOdometer = $vehicle->trackerState?->odometer;
            $currentOdometer = ($rawOdometer !== null && $rawOdometer > 0 && $rawOdometer < 1_500_000)
                ? (int) $rawOdometer
                : ($vehicle->mileage ?? null);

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

        // 4. Alerts — Last 7 Days (Faults + Non-routine Tracker Alarms)
        $sevenDaysAgo = now()->subDays(6)->startOfDay();

        $faultsByDay = $vehicleIds->isEmpty() ? collect() : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('log_time', '>=', $sevenDaysAgo)
            ->whereNotNull('log_time')
            ->get(['log_time'])
            ->groupBy(fn (VehicleFault $f) => $f->log_time->format('Y-m-d'))
            ->map->count();

        $alarmsByDay = $vehicleIds->isEmpty() ? collect() : VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNotIn('alarm_type', $routineAlarmTypes)
            ->where('gps_time', '>=', $sevenDaysAgo)
            ->whereNotNull('gps_time')
            ->get(['gps_time'])
            ->groupBy(fn (VehicleAlarm $a) => $a->gps_time->format('Y-m-d'))
            ->map->count();

        $faultsTrend = collect(range(6, 0))->map(function (int $daysAgo) use ($faultsByDay, $alarmsByDay) {
            $date = now()->subDays($daysAgo);
            $key = $date->format('Y-m-d');

            return [
                'date' => $date->format('D'),
                'count' => (int) ($faultsByDay->get($key, 0) + $alarmsByDay->get($key, 0)),
            ];
        });

        // 5. Active Alerts Feed (Top 6 merged Faults + Tracker Alarms)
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
                'description' => $fault->meaning ?? $fault->obd_description ?? 'Diagnostic fault reported.',
                'severity' => $fault->severity ?? 2,
                'logTime' => $fault->log_time?->toIso8601String() ?? $fault->created_at?->toIso8601String(),
            ]);

        $recentAlarms = $vehicleIds->isEmpty() ? collect() : $openAlarmsQuery()
            ->with('vehicle:id,name,license_plate,make,model')
            ->latest('gps_time')
            ->limit(6)
            ->get()
            ->map(function (VehicleAlarm $alarm) use ($alarmLabels, $highSeverityTypes) {
                $type = (string) $alarm->alarm_type;
                $label = $alarmLabels[$type] ?? ucfirst(preg_replace('/(?<!^)[A-Z]/', ' $0', $type));
                $description = ($alarm->alarm_description && $alarm->alarm_description !== $type)
                    ? $alarm->alarm_description
                    : "{$label} triggered.";

                return [
                    'id' => "alarm-{$alarm->id}",
                    'vehicleId' => $alarm->vehicle_id,
                    'vehicle' => $alarm->vehicle->license_plate ?? $alarm->vehicle->name,
                    'title' => $label,
                    'description' => $description,
                    'severity' => in_array($type, $highSeverityTypes, true) ? 3 : 2,
                    'logTime' => $alarm->gps_time?->toIso8601String() ?? $alarm->created_at?->toIso8601String(),
                ];
            });

        $activeAlerts = $recentFaults
            ->concat($recentAlarms)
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
