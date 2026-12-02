<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\MaintenanceSchedule;
use App\Models\Vehicle;
use App\Models\VehicleAlarm;
use App\Models\VehicleAssignment;
use App\Models\VehicleDocument;
use App\Models\VehicleExpense;
use App\Models\VehicleFuelEntry;
use App\Models\VehicleTrip;
use App\Services\SystemLogService;
use Barryvdh\DomPDF\Facade\Pdf as DomPdf;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Spatie\SimpleExcel\SimpleExcelWriter;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

class ReportController extends Controller
{
    use ResolvesCompany;

    private const IDLE_LITRES_PER_HOUR = 1.5;

    private const DEFAULT_PRICE_PER_LITRE = 1100.0;

    public function index(Request $request): InertiaResponse
    {
        $company = $this->currentCompany($request);

        return Inertia::render('company/reports/index', [
            'categories' => $company->vehicles()
                ->distinct()
                ->whereNotNull('category')
                ->orderBy('category')
                ->pluck('category'),
            'vehicles' => $company->vehicles()
                ->select('id', 'license_plate', 'make', 'model')
                ->orderBy('license_plate')
                ->get(),
        ]);
    }

    public function download(Request $request, SystemLogService $systemLog): HttpResponse
    {
        $company = $this->currentCompany($request);

        $type = (string) $request->route('type');
        $format = (string) $request->route('format');

        $allowedTypes = [
            'fleet-summary',
            'trips',
            'alarms',
            'driver-scorecard',
            'idle-utilization',
            'fuel',
            'expenses',
            'maintenance',
        ];

        abort_unless(in_array($type, $allowedTypes, true), 404, "Report type '{$type}' not found");

        $startDate = $request->date('from')
            ? Carbon::parse($request->input('from'))->startOfDay()
            : now()->subDays(7)->startOfDay();
        $endDate = $request->date('to')
            ? Carbon::parse($request->input('to'))->endOfDay()
            : now()->endOfDay();

        $usesDateRange = ! in_array($type, ['fleet-summary', 'maintenance'], true);

        $description = $usesDateRange
            ? sprintf(
                'Exported %s report (%s) for %s to %s.',
                str_replace('-', ' ', $type),
                strtoupper($format),
                $startDate->toDateString(),
                $endDate->toDateString(),
            )
            : sprintf(
                'Exported %s report (%s).',
                str_replace('-', ' ', $type),
                strtoupper($format),
            );

        $systemLog->log(
            event: 'report.exported',
            description: $description,
            metadata: array_filter([
                'report_type' => $type,
                'format' => $format,
                'date_from' => $usesDateRange ? $startDate->toDateString() : null,
                'date_to' => $usesDateRange ? $endDate->toDateString() : null,
                'vehicle_id' => $request->input('vehicle_id', 'all'),
                'category' => $request->input('category', 'all'),
                'alarm_category' => $type === 'alarms' ? $request->input('alarm_category', 'all') : null,
                'alarm_status' => $type === 'alarms' ? $request->input('alarm_status', 'all') : null,
            ], fn ($v) => $v !== null),
            company: $company,
            request: $request,
            category: 'report',
            severity: 'info',
        );

        return match ($type) {
            'fleet-summary' => $this->exportFleetSummary($request, $company, $format),
            'trips' => $this->exportTrips($request, $company, $format, $startDate, $endDate),
            'alarms' => $this->exportAlarms($request, $company, $format, $startDate, $endDate),
            'driver-scorecard' => $this->exportDriverScorecard($request, $company, $format, $startDate, $endDate),
            'idle-utilization' => $this->exportIdleUtilization($request, $company, $format, $startDate, $endDate),
            'fuel' => $this->exportFuel($request, $company, $format, $startDate, $endDate),
            'expenses' => $this->exportExpenses($request, $company, $format, $startDate, $endDate),
            'maintenance' => $this->exportMaintenance($request, $company, $format),
        };
    }

    protected function exportFleetSummary(Request $request, Company $company, string $format): HttpResponse
    {
        $vehicles = $this->filteredVehiclesQuery($request, $company)->get();
        $activeAssignments = $this->loadActiveAssignments($vehicles->pluck('id'));

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-fleet-summary.csv");
            foreach ($vehicles as $vehicle) {
                $state = $vehicle->trackerState;
                $odometer = (float) ($state?->odometer ?? $vehicle->mileage ?? 0);

                $writer->addRow([
                    'Plate' => $vehicle->license_plate,
                    'Make' => $vehicle->make,
                    'Model' => $vehicle->model,
                    'Category' => $vehicle->category ?? '—',
                    'Driver' => $activeAssignments->get($vehicle->id)?->companyUser?->user?->full_name ?? 'Unassigned',
                    'Status' => ucfirst((string) $vehicle->status),
                    'Online' => $state?->isOnline() ? 'Yes' : 'No',
                    'Odometer (km)' => round($odometer, 1),
                    'Fuel Level (L)' => $state?->fuel_level !== null ? round((float) $state->fuel_level, 1) : '—',
                    'Fuel Level (%)' => $state?->fuel_level_percent !== null ? (int) $state->fuel_level_percent : '—',
                    'Battery (V)' => $state?->battery_voltage !== null ? round((float) $state->battery_voltage, 1) : '—',
                    'Coolant (°C)' => $state?->coolant_temp !== null ? round((float) $state->coolant_temp, 0) : '—',
                    'Open Alarms' => (int) ($vehicle->open_alarms_count ?? 0),
                    'Open Faults' => (int) ($vehicle->faults_count ?? 0),
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        $vehicles->each(function ($vehicle) use ($activeAssignments) {
            $vehicle->current_driver_name = $activeAssignments->get($vehicle->id)?->companyUser?->user?->full_name;
        });

        return DomPdf::loadView('reports.fleet-summary', [
            'company' => $company,
            'vehicles' => $vehicles,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->download("{$company->slug}-fleet-summary.pdf");
    }

    protected function exportTrips(Request $request, Company $company, string $format, Carbon $start, Carbon $end): HttpResponse
    {
        $vehicles = $this->baseVehiclesQuery($request, $company)
            ->with([
                'trips' => function ($q) use ($start, $end) {
                    $q->whereBetween('start_time', [$start, $end])
                        ->with('companyUser.user')
                        ->orderBy('start_time', 'desc');
                },
            ])
            ->get();

        $activeAssignments = $this->loadActiveAssignments($vehicles->pluck('id'));

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-trips.csv");
            foreach ($vehicles as $vehicle) {
                $fallbackDriver = $activeAssignments->get($vehicle->id)?->companyUser?->user?->full_name;

                foreach ($vehicle->trips as $trip) {
                    $driverName = $trip->companyUser?->user?->full_name
                        ?? $trip->driver_name
                        ?? $fallbackDriver
                        ?? 'Unassigned';

                    $writer->addRow([
                        'Plate' => $vehicle->license_plate,
                        'Driver' => $driverName,
                        'Start Time' => $trip->start_time?->toDateTimeString(),
                        'End Time' => $trip->end_time?->toDateTimeString(),
                        'Start Location' => $trip->start_address ?? ($trip->start_latitude ? "{$trip->start_latitude}, {$trip->start_longitude}" : '—'),
                        'End Location' => $trip->end_address ?? ($trip->end_latitude ? "{$trip->end_latitude}, {$trip->end_longitude}" : '—'),
                        'Distance (km)' => round((float) ($trip->distance_km ?? 0), 2),
                        'Duration (min)' => $trip->duration_seconds ? round($trip->duration_seconds / 60, 1) : 0,
                        'Idle (min)' => (int) ($trip->idle_minutes ?? 0),
                        'Fuel Burned (L)' => $trip->fuel_consumed !== null ? round((float) $trip->fuel_consumed, 2) : '—',
                        'Avg Speed (km/h)' => round((float) ($trip->average_speed_km_per_hr ?? 0), 1),
                        'Max Speed (km/h)' => round((float) ($trip->max_speed_km_per_hr ?? 0), 1),
                        'Score' => $trip->score !== null ? round((float) $trip->score, 1) : '—',
                        'Grade' => $trip->grade ?? '—',
                    ]);
                }
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        $vehicles->each(function ($vehicle) use ($activeAssignments) {
            $vehicle->current_driver_name = $activeAssignments->get($vehicle->id)?->companyUser?->user?->full_name;
        });

        return DomPdf::loadView('reports.trips-summary', [
            'company' => $company,
            'vehicles' => $vehicles,
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download("{$company->slug}-trips.pdf");
    }

    protected function exportAlarms(Request $request, Company $company, string $format, Carbon $start, Carbon $end): HttpResponse
    {
        $vehicleIds = $this->baseVehiclesQuery($request, $company)->pluck('id');
        $alarmCategory = $request->string('alarm_category', 'all')->toString();
        $alarmStatus = $request->string('alarm_status', 'all')->toString();

        $categoryTypes = [
            'geofence' => ['geofenceBreach', 'geofenceEnter', 'geofenceExit'],
            'fuel' => ['lowFuel'],
            'compliance' => ['maintenanceDueSoon', 'maintenanceOverdue', 'documentExpiringSoon', 'documentExpired'],
            'diagnostics' => ['checkEngineLight', 'highCoolantTemp', 'alternatorFault', 'lowBattery', 'fault', 'dtc'],
            'behavior' => ['deviceOverspeed', 'overspeed', 'hardAcceleration', 'hardBraking', 'hardCornering', 'harshAcceleration', 'harshBraking', 'harshCornering', 'excessiveIdling'],
            'security' => ['sos', 'tamper', 'tampering', 'removing', 'powerCut', 'powerOff', 'accident', 'crash', 'tow', 'movement'],
        ];

        $query = VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('gps_time', [$start, $end])
                    ->orWhere(function ($sub) use ($start, $end) {
                        $sub->whereNull('gps_time')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->when(
                isset($categoryTypes[$alarmCategory]),
                fn ($q) => $q->whereIn('alarm_type', $categoryTypes[$alarmCategory])
            )
            ->when($alarmStatus === 'active', fn ($q) => $q->whereNull('acknowledged_at'))
            ->when($alarmStatus === 'resolved', fn ($q) => $q->whereNotNull('acknowledged_at'))
            ->with(['vehicle:id,license_plate,make,model', 'geofence:id,name'])
            ->orderByRaw('COALESCE(gps_time, created_at) DESC');

        $formatSeverity = function (VehicleAlarm $alarm): string {
            return match ($alarm->severity()) {
                4 => 'Critical',
                3 => 'High',
                2 => 'Warning',
                default => 'Info',
            };
        };

        $formatTypeLabel = function (?string $type): string {
            return match ($type) {
                'geofenceBreach' => 'Geofence Breach',
                'geofenceEnter' => 'Geofence Entered',
                'geofenceExit' => 'Geofence Exited',
                'lowFuel' => 'Low Fuel Level',
                'maintenanceDueSoon' => 'Maintenance Due Soon',
                'maintenanceOverdue' => 'Maintenance Overdue',
                'documentExpiringSoon' => 'Document Expiring Soon',
                'documentExpired' => 'Document Expired',
                'checkEngineLight' => 'Check Engine Light (MIL)',
                'highCoolantTemp' => 'Engine Overheating',
                'alternatorFault' => 'Alternator Fault',
                'lowBattery' => 'Low Battery Voltage',
                'deviceOverspeed', 'overspeed' => 'Overspeed',
                'hardAcceleration', 'harshAcceleration' => 'Harsh Acceleration',
                'hardBraking', 'harshBraking' => 'Harsh Braking',
                'hardCornering', 'harshCornering' => 'Hard Cornering',
                'powerCut' => 'Tracker Unplugged / Power Cut',
                default => ucwords(str_replace(['_', '-'], ' ', preg_replace('/([a-z])([A-Z])/', '$1 $2', (string) ($type ?? 'Alert')))),
            };
        };

        if ($format === 'csv') {
            $alarms = $query->get();
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-alarms.csv");

            foreach ($alarms as $alarm) {
                $timestamp = $alarm->gps_time ?? $alarm->created_at;

                $writer->addRow([
                    'Timestamp' => $timestamp ? Carbon::parse($timestamp)->toDateTimeString() : '—',
                    'Plate' => $alarm->vehicle?->license_plate ?? '—',
                    'Vehicle' => trim(($alarm->vehicle?->make ?? '') . ' ' . ($alarm->vehicle?->model ?? '')) ?: '—',
                    'Alert Type' => $formatTypeLabel($alarm->alarm_type),
                    'Severity' => $formatSeverity($alarm),
                    'Description' => $alarm->alarm_description ?? $alarm->description ?? 'Alert triggered',
                    'Geofence' => $alarm->geofence?->name ?? '—',
                    'Status' => $alarm->acknowledged_at ? 'Resolved' : 'Active',
                    'Resolved At' => $alarm->acknowledged_at?->toDateTimeString() ?? '—',
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        $totalCount = (clone $query)->count();
        $activeCount = (clone $query)->whereNull('acknowledged_at')->count();
        $criticalHighCount = 0;

        $alarms = $query->limit(500)->get()->map(function (VehicleAlarm $alarm) use ($formatSeverity, $formatTypeLabel, &$criticalHighCount) {
            $timestamp = $alarm->gps_time ?? $alarm->created_at;
            $sev = $formatSeverity($alarm);
            if (in_array($sev, ['Critical', 'High'], true)) {
                $criticalHighCount++;
            }

            return [
                'plate' => $alarm->vehicle?->license_plate ?? '—',
                'vehicle' => trim(($alarm->vehicle?->make ?? '') . ' ' . ($alarm->vehicle?->model ?? '')),
                'timestamp' => $timestamp ? Carbon::parse($timestamp)->format('M d, Y H:i') : '—',
                'typeLabel' => $formatTypeLabel($alarm->alarm_type),
                'severity' => $sev,
                'description' => $alarm->alarm_description ?? $alarm->description ?? 'Hardware or compliance alert triggered',
                'status' => $alarm->acknowledged_at ? 'Resolved' : 'Active',
            ];
        });

        return DomPdf::loadView('reports.alarms-summary', [
            'company' => $company,
            'alarms' => $alarms,
            'totalCount' => $totalCount,
            'activeCount' => $activeCount,
            'criticalHighCount' => $criticalHighCount,
            'alarmCategory' => $alarmCategory,
            'alarmStatus' => $alarmStatus,
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download("{$company->slug}-alarms.pdf");
    }

    protected function exportDriverScorecard(Request $request, Company $company, string $format, Carbon $start, Carbon $end): HttpResponse
    {
        $vehicleIds = $this->baseVehiclesQuery($request, $company)->pluck('id');

        $trips = VehicleTrip::query()
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->whereBetween('start_time', [$start, $end])
            ->with(['vehicle:id,license_plate,make,model', 'companyUser.user'])
            ->get();

        $scorecards = $trips
            ->groupBy(fn (VehicleTrip $t) => $t->company_user_id ? "driver-{$t->company_user_id}" : "vehicle-{$t->vehicle_id}")
            ->map(function ($group) {
                $first = $group->first();
                $totalDistance = round($group->sum(fn ($t) => (float) ($t->distance_km ?? 0)), 1);

                $brakingEvents = (int) $group->sum('harsh_braking_events');
                $accelEvents = (int) $group->sum('harsh_acceleration_events');
                $overspeedEvents = (int) $group->sum('overspeed_events');
                $corneringEvents = (int) $group->sum('harsh_cornering_events');
                $idleMinutes = (int) $group->sum('idle_minutes');

                $hasStoredScores = $group->whereNotNull('score_calculated_at')->isNotEmpty();

                $brakingScore = $hasStoredScores
                    ? round((float) $group->whereNotNull('score_calculated_at')->avg('harsh_braking_score'), 1)
                    : (float) max(0, min(100, 100 - ($brakingEvents * 5)));

                $accelScore = $hasStoredScores
                    ? round((float) $group->whereNotNull('score_calculated_at')->avg('harsh_acceleration_score'), 1)
                    : (float) max(0, min(100, 100 - ($accelEvents * 4)));

                $speedScore = $hasStoredScores
                    ? round((float) $group->whereNotNull('score_calculated_at')->avg('speeding_score'), 1)
                    : (float) max(0, min(100, 100 - ($overspeedEvents * 10)));

                $cornerScore = $hasStoredScores
                    ? round((float) $group->whereNotNull('score_calculated_at')->avg('hard_cornering_score'), 1)
                    : (float) max(0, min(100, 100 - ($corneringEvents * 4)));

                $idleScore = $hasStoredScores
                    ? round((float) $group->whereNotNull('score_calculated_at')->avg('idling_score'), 1)
                    : (float) max(0, min(100, 100 - (int) floor(max(0, $idleMinutes - 10) / 5)));

                $overall = round(($brakingScore + $accelScore + $speedScore + $cornerScore + $idleScore) / 5, 1);

                return [
                    'driver_name' => $first->companyUser?->user?->full_name ?? $first->driver_name ?? 'Unassigned',
                    'plate' => $group->pluck('vehicle.license_plate')->filter()->unique()->implode(', '),
                    'trip_count' => $group->count(),
                    'distance_km' => $totalDistance,
                    'score' => $overall,
                    'grade' => match (true) {
                        $overall >= 90 => 'A',
                        $overall >= 80 => 'B',
                        $overall >= 70 => 'C',
                        $overall >= 60 => 'D',
                        default => 'F',
                    },
                    'harsh_braking_score' => $brakingScore,
                    'harsh_braking_events' => $brakingEvents,
                    'harsh_acceleration_score' => $accelScore,
                    'harsh_acceleration_events' => $accelEvents,
                    'speeding_score' => $speedScore,
                    'overspeed_events' => $overspeedEvents,
                    'hard_cornering_score' => $cornerScore,
                    'harsh_cornering_events' => $corneringEvents,
                    'idling_score' => $idleScore,
                    'idle_minutes' => $idleMinutes,
                ];
            })
            ->sortByDesc('score')
            ->values();

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-driver-scorecard.csv");
            foreach ($scorecards as $row) {
                $writer->addRow([
                    'Driver' => $row['driver_name'],
                    'Vehicle(s)' => $row['plate'],
                    'Trips' => $row['trip_count'],
                    'Distance (km)' => $row['distance_km'],
                    'Overall Score' => $row['score'],
                    'Grade' => $row['grade'],
                    'Braking Score' => $row['harsh_braking_score'],
                    'Harsh Braking Events' => $row['harsh_braking_events'],
                    'Accel Score' => $row['harsh_acceleration_score'],
                    'Harsh Accel Events' => $row['harsh_acceleration_events'],
                    'Speeding Score' => $row['speeding_score'],
                    'Overspeed Events' => $row['overspeed_events'],
                    'Cornering Score' => $row['hard_cornering_score'],
                    'Hard Cornering Events' => $row['harsh_cornering_events'],
                    'Idling Score' => $row['idling_score'],
                    'Idle Minutes' => $row['idle_minutes'],
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        return DomPdf::loadView('reports.driver-scorecard', [
            'company' => $company,
            'scorecards' => $scorecards,
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'landscape')
            ->download("{$company->slug}-driver-scorecard.pdf");
    }

    protected function exportIdleUtilization(Request $request, Company $company, string $format, Carbon $start, Carbon $end): HttpResponse
    {
        $vehicles = $this->baseVehiclesQuery($request, $company)
            ->with([
                'trackerState',
                'trips' => fn ($q) => $q->whereBetween('start_time', [$start, $end]),
            ])
            ->get();

        $rows = $vehicles->map(function (Vehicle $vehicle) {
            $drivingMins = round(($vehicle->trips->sum('duration_seconds') ?? 0) / 60, 1);
            $idleMins = (int) ($vehicle->trips->sum('idle_minutes') ?? 0);
            $totalRuntimeMins = $drivingMins + $idleMins;
            $idlePct = $totalRuntimeMins > 0 ? round(($idleMins / $totalRuntimeMins) * 100, 1) : 0.0;
            $estIdleFuelLiters = round(($idleMins / 60) * self::IDLE_LITRES_PER_HOUR, 2);

            return [
                'vehicle' => $vehicle,
                'plate' => $vehicle->license_plate,
                'model' => trim("{$vehicle->make} {$vehicle->model}"),
                'trips_count' => $vehicle->trips->count(),
                'distance_km' => round((float) $vehicle->trips->sum('distance_km'), 1),
                'driving_hours' => round($drivingMins / 60, 1),
                'idle_minutes' => $idleMins,
                'idle_pct' => $idlePct,
                'est_idle_fuel_l' => $estIdleFuelLiters,
            ];
        });

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-idle-utilization.csv");
            foreach ($rows as $row) {
                $writer->addRow([
                    'Plate' => $row['plate'],
                    'Vehicle' => $row['model'],
                    'Trips' => $row['trips_count'],
                    'Distance (km)' => $row['distance_km'],
                    'Driving Hours' => $row['driving_hours'],
                    'Idle Minutes' => $row['idle_minutes'],
                    'Idle %' => "{$row['idle_pct']}%",
                    'Est. Idle Fuel Waste (L)' => $row['est_idle_fuel_l'],
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        return DomPdf::loadView('reports.idle-utilization', [
            'company' => $company,
            'vehicles' => $vehicles,
            'rows' => $rows,
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download("{$company->slug}-idle-utilization.pdf");
    }

    protected function exportFuel(Request $request, Company $company, string $format, Carbon $start, Carbon $end): HttpResponse
    {
        $vehicles = $this->baseVehiclesQuery($request, $company)->with('trackerState')->get();
        $vehicleIds = $vehicles->pluck('id');

        $entries = VehicleFuelEntry::query()
            ->where('company_id', $company->id)
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with(['vehicle:id,license_plate,make,model', 'vendor:id,name'])
            ->latest('date')
            ->get();

        $totalPurchased = round((float) $entries->sum('litres'), 1);
        $totalSpend = round((float) $entries->sum(fn ($e) => (float) $e->litres * (float) $e->price_per_litre), 2);
        $avgPrice = $totalPurchased > 0 ? round($totalSpend / $totalPurchased, 2) : self::DEFAULT_PRICE_PER_LITRE;

        $tripsByVehicle = DB::table('vehicle_trips')
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->whereBetween('start_time', [$start, $end])
            ->groupBy('vehicle_id')
            ->selectRaw('
                vehicle_id,
                COALESCE(SUM(distance_km), 0) as distance_km,
                COALESCE(SUM(fuel_consumed), 0) as burned_litres,
                COALESCE(SUM(idle_minutes), 0) as idle_minutes
            ')
            ->get()
            ->keyBy('vehicle_id');

        $receiptsByVehicle = $entries->groupBy('vehicle_id');

        $reconciliation = $vehicles->map(function (Vehicle $v) use ($receiptsByVehicle, $tripsByVehicle, $avgPrice) {
            $vReceipts = $receiptsByVehicle->get($v->id, collect());
            $t = $tripsByVehicle->get($v->id);

            $purchased = round((float) $vReceipts->sum('litres'), 1);
            $spend = round((float) $vReceipts->sum(fn ($e) => (float) $e->litres * (float) $e->price_per_litre), 2);
            $burned = round((float) ($t->burned_litres ?? 0), 1);
            $dist = round((float) ($t->distance_km ?? 0), 1);
            $idleMins = (int) ($t->idle_minutes ?? 0);
            $idleWasteLitres = round(($idleMins / 60) * self::IDLE_LITRES_PER_HOUR, 1);

            $effectiveFuel = $burned > 0 ? $burned : $purchased;

            return [
                'plate' => $v->license_plate ?? "Vehicle #{$v->id}",
                'vehicle' => trim("{$v->make} {$v->model}") ?: '—',
                'purchased_litres' => $purchased,
                'burned_litres' => $burned,
                'variance_litres' => ($purchased > 0 && $burned > 0) ? round($purchased - $burned, 1) : null,
                'spend' => $spend,
                'distance_km' => $dist,
                'km_per_litre' => ($effectiveFuel > 0 && $dist > 0) ? round($dist / $effectiveFuel, 2) : null,
                'idle_waste_cost' => round($idleWasteLitres * $avgPrice, 0),
            ];
        })->filter(fn ($r) => $r['purchased_litres'] > 0 || $r['burned_litres'] > 0 || $r['distance_km'] > 0)->values();

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-fuel.csv");
            foreach ($entries as $entry) {
                $writer->addRow([
                    'Date' => $entry->date?->toDateString(),
                    'Plate' => $entry->vehicle?->license_plate ?? '—',
                    'Vehicle' => trim(($entry->vehicle?->make ?? '') . ' ' . ($entry->vehicle?->model ?? '')),
                    'Litres' => round((float) $entry->litres, 2),
                    'Price / Litre (NGN)' => round((float) $entry->price_per_litre, 2),
                    'Total Cost (NGN)' => round((float) $entry->litres * (float) $entry->price_per_litre, 2),
                    'Odometer (km)' => $entry->meter_reading ?? '—',
                    'Vendor' => $entry->vendor?->name ?? '—',
                    'Reference' => $entry->reference ?? '—',
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        return DomPdf::loadView('reports.fuel-summary', [
            'company' => $company,
            'entries' => $entries,
            'reconciliation' => $reconciliation,
            'totalPurchased' => $totalPurchased,
            'totalBurned' => round((float) $reconciliation->sum('burned_litres'), 1),
            'totalSpend' => $totalSpend,
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download("{$company->slug}-fuel.pdf");
    }

    protected function exportExpenses(Request $request, Company $company, string $format, Carbon $start, Carbon $end): HttpResponse
    {
        $vehicles = $this->baseVehiclesQuery($request, $company)->get();
        $vehicleIds = $vehicles->pluck('id');

        $expenses = VehicleExpense::query()
            ->where('company_id', $company->id)
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->with(['vehicle:id,license_plate,make,model', 'vendor:id,name'])
            ->latest('date')
            ->get();

        $fuelByVehicle = DB::table('vehicle_fuel_entries')
            ->where('company_id', $company->id)
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->groupBy('vehicle_id')
            ->selectRaw('vehicle_id, COALESCE(SUM(litres * price_per_litre), 0) as fuel_spend')
            ->get()
            ->keyBy('vehicle_id');

        $distanceByVehicle = DB::table('vehicle_trips')
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->whereBetween('start_time', [$start, $end])
            ->groupBy('vehicle_id')
            ->selectRaw('vehicle_id, COALESCE(SUM(distance_km), 0) as distance_km')
            ->get()
            ->keyBy('vehicle_id');

        $expensesByVehicle = $expenses->groupBy('vehicle_id');

        $tcoRows = $vehicles->map(function (Vehicle $v) use ($expensesByVehicle, $fuelByVehicle, $distanceByVehicle) {
            $opSpend = round((float) $expensesByVehicle->get($v->id, collect())->sum('amount'), 2);
            $fuelSpend = round((float) ($fuelByVehicle->get($v->id)?->fuel_spend ?? 0), 2);
            $dist = round((float) ($distanceByVehicle->get($v->id)?->distance_km ?? 0), 1);
            $totalTco = round($opSpend + $fuelSpend, 2);

            return [
                'plate' => $v->license_plate ?? "Vehicle #{$v->id}",
                'vehicle' => trim("{$v->make} {$v->model}") ?: '—',
                'operating_spend' => $opSpend,
                'fuel_spend' => $fuelSpend,
                'total_tco' => $totalTco,
                'distance_km' => $dist,
                'cost_per_km' => ($totalTco > 0 && $dist > 0) ? round($totalTco / $dist, 2) : null,
            ];
        })->filter(fn ($r) => $r['total_tco'] > 0)->sortByDesc('total_tco')->values();

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-expenses-tco.csv");
            foreach ($expenses as $expense) {
                $writer->addRow([
                    'Date' => $expense->date?->toDateString(),
                    'Plate' => $expense->vehicle?->license_plate ?? '—',
                    'Vehicle' => trim(($expense->vehicle?->make ?? '') . ' ' . ($expense->vehicle?->model ?? '')),
                    'Category' => ExpenseController::EXPENSE_TYPES[$expense->expense_type]
                        ?? ucwords(str_replace('_', ' ', $expense->expense_type)),
                    'Amount (NGN)' => round((float) $expense->amount, 2),
                    'Recurring' => $expense->is_recurring ? ucfirst((string) ($expense->recurring_frequency ?? 'Yes')) : 'No',
                    'Vendor' => $expense->vendor?->name ?? '—',
                    'Notes' => $expense->notes ?? '—',
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        return DomPdf::loadView('reports.expenses-summary', [
            'company' => $company,
            'expenses' => $expenses,
            'tcoRows' => $tcoRows,
            'totalOperating' => round((float) $expenses->sum('amount'), 2),
            'totalFuel' => round((float) $tcoRows->sum('fuel_spend'), 2),
            'combinedTco' => round((float) $tcoRows->sum('total_tco'), 2),
            'start' => $start,
            'end' => $end,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download("{$company->slug}-expenses-tco.pdf");
    }

    protected function exportMaintenance(Request $request, Company $company, string $format): HttpResponse
    {
        $vehicles = $this->baseVehiclesQuery($request, $company)
            ->withCount(['faults' => fn ($q) => $q->whereNull('cleared_at')])
            ->with('trackerState')
            ->get();

        $vehicleIds = $vehicles->pluck('id');

        $schedules = MaintenanceSchedule::query()
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->where('active', true)
            ->with(['vehicle:id,license_plate,make,model,mileage', 'vehicle.trackerState', 'records' => fn ($q) => $q->latest('maintained_at')])
            ->get()
            ->map(function (MaintenanceSchedule $s) {
                $v = $s->vehicle;
                $currentOdo = (float) ($v?->trackerState?->odometer ?? $v?->mileage ?? 0);
                $latestRecord = $s->records->first();
                $lastOdo = (float) ($latestRecord?->odometer_km ?? $s->baseline_odometer_km ?? 0);
                $lastDate = $latestRecord?->maintained_at ?? $s->baseline_started_at;

                $remainingKm = $s->distance_interval_km
                    ? round(($lastOdo + (float) $s->distance_interval_km) - $currentOdo, 0)
                    : null;

                $daysRemaining = ($s->time_interval_days && $lastDate)
                    ? (int) now()->startOfDay()->diffInDays(Carbon::parse($lastDate)->addDays((int) $s->time_interval_days)->startOfDay(), false)
                    : null;

                $status = 'Healthy';
                if (($remainingKm !== null && $remainingKm <= 0) || ($daysRemaining !== null && $daysRemaining <= 0)) {
                    $status = 'Overdue';
                } elseif (($remainingKm !== null && $remainingKm <= 500) || ($daysRemaining !== null && $daysRemaining <= 14)) {
                    $status = 'Due Soon';
                }

                return [
                    'plate' => $v?->license_plate ?? '—',
                    'vehicle' => trim(($v?->make ?? '') . ' ' . ($v?->model ?? '')),
                    'task' => $s->name,
                    'current_odo' => $currentOdo,
                    'remaining_km' => $remainingKm,
                    'days_remaining' => $daysRemaining,
                    'status' => $status,
                ];
            });

        $documents = VehicleDocument::query()
            ->whereIn('vehicle_id', $vehicleIds->isEmpty() ? [0] : $vehicleIds)
            ->with(['vehicle:id,license_plate,make,model', 'document:id,title'])
            ->orderBy('expires_at')
            ->get()
            ->map(function (VehicleDocument $doc) {
                $daysLeft = $doc->expires_at
                    ? (int) now()->startOfDay()->diffInDays($doc->expires_at->startOfDay(), false)
                    : null;

                $status = match (true) {
                    $daysLeft !== null && $daysLeft < 0 => 'Expired',
                    $daysLeft !== null && $daysLeft <= 30 => 'Expiring Soon',
                    default => 'Valid',
                };

                return [
                    'plate' => $doc->vehicle?->license_plate ?? '—',
                    'title' => $doc->document_title ?? $doc->document?->title ?? 'Document',
                    'expires_at' => $doc->expires_at?->toDateString() ?? '—',
                    'days_left' => $daysLeft,
                    'status' => $status,
                ];
            });

        if ($format === 'csv') {
            $writer = SimpleExcelWriter::streamDownload("{$company->slug}-maintenance-compliance.csv");
            foreach ($schedules as $row) {
                $writer->addRow([
                    'Record Type' => 'Maintenance Schedule',
                    'Plate' => $row['plate'],
                    'Item' => $row['task'],
                    'Remaining / Expiry' => trim(collect([
                        $row['remaining_km'] !== null ? "{$row['remaining_km']} km" : null,
                        $row['days_remaining'] !== null ? "{$row['days_remaining']} days" : null,
                    ])->filter()->implode(' / ')) ?: '—',
                    'Status' => $row['status'],
                ]);
            }
            foreach ($documents as $doc) {
                $writer->addRow([
                    'Record Type' => 'Compliance Document',
                    'Plate' => $doc['plate'],
                    'Item' => $doc['title'],
                    'Remaining / Expiry' => $doc['expires_at'],
                    'Status' => $doc['status'],
                ]);
            }

            return response()->stream(fn () => $writer->toBrowser(), 200);
        }

        return DomPdf::loadView('reports.maintenance-summary', [
            'company' => $company,
            'vehicles' => $vehicles,
            'schedules' => $schedules,
            'documents' => $documents,
            'generatedAt' => now(),
        ])
            ->setPaper('a4', 'portrait')
            ->download("{$company->slug}-maintenance-compliance.pdf");
    }

    protected function baseVehiclesQuery(Request $request, Company $company): Builder|Relation
    {
        return $company->vehicles()
            ->when($request->filled('vehicle_id') && $request->input('vehicle_id') !== 'all', fn ($q) => $q->where('id', $request->input('vehicle_id')))
            ->when($request->filled('category') && $request->input('category') !== 'all', fn ($q) => $q->where('category', $request->input('category')))
            ->orderBy('license_plate');
    }

    protected function filteredVehiclesQuery(Request $request, Company $company): Builder|Relation
    {
        return $this->baseVehiclesQuery($request, $company)
            ->withCount([
                'faults' => fn ($q) => $q->whereNull('cleared_at'),
                'alarms as open_alarms_count' => fn ($q) => $q->whereNull('acknowledged_at'),
            ])
            ->with('trackerState')
            ->when($request->filled('status') && $request->input('status') !== 'all', fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('connectivity') && $request->input('connectivity') !== 'all', function ($q) use ($request) {
                $q->whereHas('trackerState', fn ($ts) => $ts->where('is_online', $request->input('connectivity') === 'online'));
            });
    }

    protected function loadActiveAssignments($vehicleIds)
    {
        return VehicleAssignment::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where(function ($q) {
                $q->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString());
            })
            ->with('companyUser.user')
            ->latest('start_date')
            ->get()
            ->keyBy('vehicle_id');
    }
}