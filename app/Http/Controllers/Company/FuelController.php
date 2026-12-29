<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleFuelEntry;
use App\Models\VehicleFuelSnapshot;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FuelController extends Controller
{
    use ResolvesCompany;

    // Average stationary engine idle consumption (L/hour) used when CAN idle delta isn't isolated
    private const IDLE_LITRES_PER_HOUR = 1.5;

    // Fallback Naira/L price if no receipts have been logged in the selected period
    private const DEFAULT_PRICE_PER_LITRE = 1200.0;

    private const LINE_PALETTE = [
        '#89c44b', // Brand Green
        '#2563eb', // Blue
        '#d97706', // Amber
        '#7c3aed', // Violet
        '#dc2626', // Red
        '#0891b2', // Cyan
        '#0f172a', // Brand Navy
        '#db2777', // Pink
    ];

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $range = $request->string('range', '30d')->toString();
        if (! in_array($range, ['7d', '30d', '90d', 'all'], true)) {
            $range = '30d';
        }

        $vehicleId = $request->integer('vehicle_id') ?: null;

        $startDate = match ($range) {
            '7d' => Carbon::today()->subDays(6),
            '30d' => Carbon::today()->subDays(29),
            '90d' => Carbon::today()->subDays(89),
            default => null,
        };

        $vehicles = Vehicle::query()
            ->where('company_id', $company->id)
            ->with('trackerState:vehicle_id,odometer,fuel_level,fuel_level_percent,reported_at')
            ->orderBy('license_plate')
            ->get(['id', 'license_plate', 'make', 'model', 'mileage', 'engine_type']);

        $fuelVehicles = $vehicles->filter(
            fn (Vehicle $v) => ($v->engine_type ?? Vehicle::ENGINE_PETROL) !== Vehicle::ENGINE_EV
        )->values();

        $evVehiclesCount = $vehicles->count() - $fuelVehicles->count();

        $scopedVehicles = $vehicleId
            ? $vehicles->where('id', $vehicleId)->values()
            : $vehicles;

        $scopedVehicleIds = $scopedVehicles->pluck('id')->all();

        $scopedFuelVehicleIds = $scopedVehicles
            ->filter(fn (Vehicle $v) => ($v->engine_type ?? Vehicle::ENGINE_PETROL) !== Vehicle::ENGINE_EV)
            ->pluck('id')
            ->all();

        // 1. Paginated Manual Fuel Receipts Ledger
        $entriesQuery = VehicleFuelEntry::query()
            ->where('company_id', $company->id)
            ->with(['vehicle:id,license_plate,make,model', 'vendor:id,name'])
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()));

        $entries = (clone $entriesQuery)
            ->latest('date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (VehicleFuelEntry $entry) => [
                'id' => $entry->id,
                'vehicleId' => $entry->vehicle_id,
                'vehicle' => $entry->vehicle?->license_plate ?? '—',
                'vehicleLabel' => trim("{$entry->vehicle?->make} {$entry->vehicle?->model}") ?: null,
                'vendor' => $entry->vendor?->name,
                'reference' => $entry->reference,
                'date' => $entry->date?->toIso8601String(),
                'litres' => round((float) $entry->litres, 1),
                'pricePerLitre' => round((float) $entry->price_per_litre, 2),
                'total' => round((float) ($entry->litres * $entry->price_per_litre), 2),
                'meterReading' => $entry->meter_reading !== null ? round((float) $entry->meter_reading, 1) : null,
            ]);

        // 2. Manual Receipts Aggregates
        $receiptTotals = DB::table('vehicle_fuel_entries')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->selectRaw('
                COALESCE(SUM(litres), 0) as total_litres,
                COALESCE(SUM(litres * price_per_litre), 0) as total_cost,
                COUNT(*) as entries_count
            ')
            ->first();

        $purchasedLitres = round((float) ($receiptTotals->total_litres ?? 0), 1);
        $totalCost = round((float) ($receiptTotals->total_cost ?? 0), 2);
        $entriesCount = (int) ($receiptTotals->entries_count ?? 0);
        $avgPricePerLitre = $purchasedLitres > 0
            ? round($totalCost / $purchasedLitres, 2)
            : self::DEFAULT_PRICE_PER_LITRE;

        $receiptsByVehicle = DB::table('vehicle_fuel_entries')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->groupBy('vehicle_id')
            ->selectRaw('
                vehicle_id,
                COALESCE(SUM(litres), 0) as purchased_litres,
                COALESCE(SUM(litres * price_per_litre), 0) as spend,
                COUNT(*) as refuels_count
            ')
            ->get()
            ->keyBy('vehicle_id');

        // 3. Telematics Trip Aggregates (scoped to non-EV vehicles for fuel/idle loss)
        $tripBaseQuery = DB::table('vehicle_trips')
            ->whereIn('vehicle_id', empty($scopedFuelVehicleIds) ? [0] : $scopedFuelVehicleIds)
            ->when($startDate, fn ($q) => $q->where('start_time', '>=', $startDate->copy()->startOfDay()));

        $tripTotals = (clone $tripBaseQuery)
            ->selectRaw('
                COALESCE(SUM(distance_km), 0) as total_distance_km,
                COALESCE(SUM(fuel_consumed), 0) as burned_litres,
                COALESCE(SUM(idle_minutes), 0) as total_idle_minutes,
                COALESCE(SUM(harsh_acceleration_events), 0) as total_harsh_accel,
                COALESCE(SUM(overspeed_events), 0) as total_overspeed
            ')
            ->first();

        $totalDistanceKm = round((float) ($tripTotals->total_distance_km ?? 0), 1);
        $burnedLitres = round((float) ($tripTotals->burned_litres ?? 0), 1);
        $totalIdleMinutes = (int) ($tripTotals->total_idle_minutes ?? 0);

        // Scope numerator distance to CAN-equipped trips when burned fuel is present
        $canDistanceKm = round((float) (clone $tripBaseQuery)
            ->where('fuel_consumed', '>', 0)
            ->sum('distance_km'), 1);

        $effectiveFuelForEconomy = $burnedLitres > 0 ? $burnedLitres : $purchasedLitres;
        $effectiveDistanceForEconomy = $burnedLitres > 0 ? $canDistanceKm : $totalDistanceKm;

        $fleetKmPerLitre = ($effectiveFuelForEconomy > 0 && $effectiveDistanceForEconomy > 0)
            ? round($effectiveDistanceForEconomy / $effectiveFuelForEconomy, 2)
            : null;

        $costPerKm = ($totalCost > 0 && $totalDistanceKm > 0)
            ? round($totalCost / $totalDistanceKm, 2)
            : null;

        $varianceLitres = ($purchasedLitres > 0 && $burnedLitres > 0)
            ? round($purchasedLitres - $burnedLitres, 1)
            : null;

        $idleWasteLitres = round(($totalIdleMinutes / 60) * self::IDLE_LITRES_PER_HOUR, 1);
        $idleWasteCost = round($idleWasteLitres * $avgPricePerLitre, 2);

        // 4. Ignition-On Fuel Level Line Chart (Phase 3, Item 7)
        $ignitionSnapshots = empty($scopedFuelVehicleIds)
            ? collect()
            : VehicleFuelSnapshot::query()
                ->whereIn('vehicle_id', $scopedFuelVehicleIds)
                ->where('event_type', VehicleFuelSnapshot::EVENT_IGNITION_ON)
                ->when($startDate, fn ($q) => $q->where('recorded_at', '>=', $startDate->copy()->startOfDay()))
                ->orderBy('recorded_at')
                ->orderBy('id')
                ->get();

        $ignitionSnapshotCounts = $ignitionSnapshots
            ->groupBy('vehicle_id')
            ->map(fn ($group) => $group->count());

        $hasLitresData = $ignitionSnapshots->contains(fn (VehicleFuelSnapshot $s) => $s->fuel_litres !== null && $s->fuel_litres > 0);
        $hasPercentData = $ignitionSnapshots->contains(fn (VehicleFuelSnapshot $s) => $s->fuel_percent !== null && $s->fuel_percent > 0);

        $requestedMetric = $request->string('metric', 'litres')->toString();
        $fuelMetric = in_array($requestedMetric, ['litres', 'percent'], true)
            ? $requestedMetric
            : 'litres';

        // Automatically switch to percent when only tank percentage sensors are present
        if ($fuelMetric === 'litres' && ! $hasLitresData && $hasPercentData) {
            $fuelMetric = 'percent';
        }

        $vehiclesById = $vehicles->keyBy('id');
        $seriesMeta = [];
        $colorIdx = 0;
        $lastByVehicle = [];
        $pointsByTimestamp = [];

        foreach ($ignitionSnapshots as $snapshot) {
            $vid = $snapshot->vehicle_id;
            $veh = $vehiclesById->get($vid);
            if (! $veh) {
                continue;
            }

            $value = $fuelMetric === 'percent' ? $snapshot->fuel_percent : $snapshot->fuel_litres;
            if ($value === null) {
                continue;
            }

            $plate = $veh->license_plate ?? "Vehicle #{$vid}";
            $engineType = $veh->engine_type ?? Vehicle::ENGINE_PETROL;

            if (! isset($seriesMeta[$vid])) {
                $seriesMeta[$vid] = [
                    'vehicleId' => $vid,
                    'plate' => $plate,
                    'label' => trim("{$veh->make} {$veh->model}") ?: $plate,
                    'engineType' => $engineType,
                    'color' => self::LINE_PALETTE[$colorIdx % count(self::LINE_PALETTE)],
                    'dataKey' => "v_{$vid}",
                    'pointsCount' => 0,
                    'latestLitres' => null,
                    'latestPercent' => null,
                ];
                $colorIdx++;
            }

            $prev = $lastByVehicle[$vid] ?? null;
            $delta = null;
            if ($prev !== null) {
                $prevVal = $fuelMetric === 'percent' ? $prev['percent'] : $prev['litres'];
                if ($prevVal !== null) {
                    $delta = round((float) $value - (float) $prevVal, 1);
                }
            }

            $seriesMeta[$vid]['pointsCount']++;
            $seriesMeta[$vid]['latestLitres'] = $snapshot->fuel_litres !== null ? round($snapshot->fuel_litres, 1) : $seriesMeta[$vid]['latestLitres'];
            $seriesMeta[$vid]['latestPercent'] = $snapshot->fuel_percent ?? $seriesMeta[$vid]['latestPercent'];

            $tsSec = $snapshot->recorded_at->getTimestamp();
            $lagosTime = $snapshot->recorded_at->copy()->timezone('Africa/Lagos');

            if (! isset($pointsByTimestamp[$tsSec])) {
                $pointsByTimestamp[$tsSec] = [
                    'ts' => $tsSec * 1000,
                    'label' => $lagosTime->format('M d, H:i'),
                    'fullDate' => $lagosTime->format('M d, Y g:i A') . ' WAT',
                ];
            }

            $pointsByTimestamp[$tsSec]["v_{$vid}"] = $fuelMetric === 'percent'
                ? (int) $value
                : round((float) $value, 1);

            $pointsByTimestamp[$tsSec]["meta_{$vid}"] = [
                'plate' => $plate,
                'engineType' => $engineType,
                'litres' => $snapshot->fuel_litres !== null ? round($snapshot->fuel_litres, 1) : null,
                'percent' => $snapshot->fuel_percent,
                'odometerKm' => $snapshot->odometer_km !== null ? round($snapshot->odometer_km, 0) : null,
                'delta' => $delta,
                'unit' => $fuelMetric === 'percent' ? '%' : 'L',
            ];

            $lastByVehicle[$vid] = [
                'litres' => $snapshot->fuel_litres,
                'percent' => $snapshot->fuel_percent,
            ];
        }

        ksort($pointsByTimestamp);

        $ignitionFuelChart = [
            'metric' => $fuelMetric,
            'hasLitresData' => $hasLitresData,
            'hasPercentData' => $hasPercentData,
            'series' => array_values($seriesMeta),
            'points' => array_values($pointsByTimestamp),
        ];

        // 5. Per-Vehicle Efficiency & Reconciliation Breakdown
        $tripsByVehicle = (clone $tripBaseQuery)
            ->groupBy('vehicle_id')
            ->selectRaw('
                vehicle_id,
                COALESCE(SUM(distance_km), 0) as distance_km,
                COALESCE(SUM(fuel_consumed), 0) as burned_litres,
                COALESCE(SUM(idle_minutes), 0) as idle_minutes,
                COALESCE(SUM(harsh_acceleration_events), 0) as harsh_accel,
                COALESCE(SUM(overspeed_events), 0) as overspeed
            ')
            ->get()
            ->keyBy('vehicle_id');

        $vehicleBreakdown = $scopedVehicles
            ->map(function (Vehicle $v) use ($receiptsByVehicle, $tripsByVehicle, $ignitionSnapshotCounts, $avgPricePerLitre) {
                $engineType = $v->engine_type ?? Vehicle::ENGINE_PETROL;
                $isEv = $engineType === Vehicle::ENGINE_EV;
                $r = $receiptsByVehicle->get($v->id);
                $t = $tripsByVehicle->get($v->id);

                $vPurchased = round((float) ($r->purchased_litres ?? 0), 1);
                $vSpend = round((float) ($r->spend ?? 0), 2);
                $vDistance = round((float) ($t->distance_km ?? 0), 1);
                $vBurned = round((float) ($t->burned_litres ?? 0), 1);
                $vIdleMins = (int) ($t->idle_minutes ?? 0);

                $vFuelUsed = $vBurned > 0 ? $vBurned : $vPurchased;
                $vKmPerL = (! $isEv && $vFuelUsed > 0 && $vDistance > 0)
                    ? round($vDistance / $vFuelUsed, 2)
                    : null;

                $vCostPerKm = (! $isEv && $vSpend > 0 && $vDistance > 0)
                    ? round($vSpend / $vDistance, 2)
                    : null;

                $vVariance = (! $isEv && $vPurchased > 0 && $vBurned > 0)
                    ? round($vPurchased - $vBurned, 1)
                    : null;

                $vIdleLitres = $isEv ? 0.0 : round(($vIdleMins / 60) * self::IDLE_LITRES_PER_HOUR, 1);

                return [
                    'id' => $v->id,
                    'plate' => $v->license_plate ?? "Vehicle #{$v->id}",
                    'label' => trim("{$v->make} {$v->model}") ?: '—',
                    'engineType' => $engineType,
                    'ignitionEventsCount' => (int) ($ignitionSnapshotCounts->get($v->id) ?? 0),
                    'purchasedLitres' => $vPurchased,
                    'burnedLitres' => $vBurned,
                    'varianceLitres' => $vVariance,
                    'spend' => $vSpend,
                    'distanceKm' => $vDistance,
                    'kmPerLitre' => $vKmPerL,
                    'costPerKm' => $vCostPerKm,
                    'idleMinutes' => $vIdleMins,
                    'idleWasteCost' => round($vIdleLitres * $avgPricePerLitre, 2),
                    'liveFuelLitres' => (! $isEv && $v->trackerState?->fuel_level !== null)
                        ? round((float) $v->trackerState->fuel_level, 1)
                        : null,
                    'liveFuelPercent' => (! $isEv && $v->trackerState?->fuel_level_percent !== null)
                        ? (int) $v->trackerState->fuel_level_percent
                        : null,
                ];
            })
            ->filter(fn ($row) => $row['engineType'] === Vehicle::ENGINE_EV
                || $row['purchasedLitres'] > 0
                || $row['burnedLitres'] > 0
                || $row['distanceKm'] > 0
                || $row['ignitionEventsCount'] > 0
                || $row['liveFuelLitres'] !== null)
            ->sortByDesc('spend')
            ->values();

        // 6. FM-03 Driver Behavior Cost-Saving Insights
        $driverInsights = DB::table('vehicle_trips')
            ->join('company_users', 'vehicle_trips.company_user_id', '=', 'company_users.id')
            ->join('users', 'company_users.user_id', '=', 'users.id')
            ->whereIn('vehicle_trips.vehicle_id', empty($scopedFuelVehicleIds) ? [0] : $scopedFuelVehicleIds)
            ->when($startDate, fn ($q) => $q->where('vehicle_trips.start_time', '>=', $startDate->copy()->startOfDay()))
            ->groupBy('company_users.id', 'users.name')
            ->selectRaw('
                company_users.id as driver_id,
                users.name as driver_name,
                COALESCE(SUM(vehicle_trips.distance_km), 0) as distance_km,
                COALESCE(SUM(vehicle_trips.fuel_consumed), 0) as burned_litres,
                COALESCE(SUM(vehicle_trips.idle_minutes), 0) as idle_minutes,
                COALESCE(SUM(vehicle_trips.harsh_acceleration_events), 0) as harsh_accel,
                COALESCE(SUM(vehicle_trips.overspeed_events), 0) as overspeed
            ')
            ->orderByDesc('idle_minutes')
            ->limit(5)
            ->get()
            ->map(function ($row) use ($avgPricePerLitre) {
                $idleMins = (int) $row->idle_minutes;
                $idleLitres = round(($idleMins / 60) * self::IDLE_LITRES_PER_HOUR, 1);
                $idleCost = round($idleLitres * $avgPricePerLitre, 0);
                $dist = round((float) $row->distance_km, 1);
                $burned = round((float) $row->burned_litres, 1);

                return [
                    'driverId' => (int) $row->driver_id,
                    'driverName' => $row->driver_name,
                    'distanceKm' => $dist,
                    'kmPerLitre' => ($burned > 0 && $dist > 0) ? round($dist / $burned, 2) : null,
                    'idleMinutes' => $idleMins,
                    'idleWasteLitres' => $idleLitres,
                    'idleWasteCost' => $idleCost,
                    'harshAccelEvents' => (int) $row->harsh_accel,
                    'overspeedEvents' => (int) $row->overspeed,
                ];
            })
            ->values();

        $vendors = Vendor::query()
            ->where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('company/fuel/index', [
            'entries' => $entries,
            'filters' => [
                'range' => $range,
                'vehicleId' => $vehicleId,
                'metric' => $fuelMetric,
            ],
            'vehicles' => $vehicles->map(fn (Vehicle $v) => [
                'id' => $v->id,
                'plate' => $v->license_plate ?? "Vehicle #{$v->id}",
                'label' => trim("{$v->make} {$v->model}"),
                'engineType' => $v->engine_type ?? Vehicle::ENGINE_PETROL,
                'currentOdometer' => $v->trackerState?->odometer ?? $v->mileage,
            ]),
            'vendors' => $vendors,
            'summary' => [
                'totalCost' => $totalCost,
                'purchasedLitres' => $purchasedLitres,
                'burnedLitres' => $burnedLitres,
                'varianceLitres' => $varianceLitres,
                'avgPricePerLitre' => $avgPricePerLitre,
                'entriesCount' => $entriesCount,
                'totalDistanceKm' => $totalDistanceKm,
                'fleetKmPerLitre' => $fleetKmPerLitre,
                'costPerKm' => $costPerKm,
                'totalIdleMinutes' => $totalIdleMinutes,
                'idleWasteLitres' => $idleWasteLitres,
                'idleWasteCost' => $idleWasteCost,
                'evVehiclesCount' => $evVehiclesCount,
                'ignitionSnapshotsCount' => $ignitionSnapshots->count(),
            ],
            'ignitionFuelChart' => $ignitionFuelChart,
            'vehicleBreakdown' => $vehicleBreakdown,
            'driverInsights' => $driverInsights,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);

        $validated = $request->validate([
            'vehicle_id' => [
                'required',
                'integer',
                Rule::exists('vehicles', 'id')->where('company_id', $company->id),
            ],
            'vendor_id' => [
                'nullable',
                'integer',
                Rule::exists('vendors', 'id')->where('company_id', $company->id),
            ],
            'date' => ['required', 'date'],
            'litres' => ['required', 'numeric', 'min:0.1', 'max:5000'],
            'price_per_litre' => ['required', 'numeric', 'min:1', 'max:100000'],
            'meter_reading' => ['nullable', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        VehicleFuelEntry::create([
            'company_id' => $company->id,
            ...$validated,
        ]);

        return back()->with('success', 'Fuel entry logged successfully.');
    }

    public function destroy(Request $request, string $company_slug, int $fuelEntry): RedirectResponse
    {
        $company = $this->currentCompany($request);

        $entry = VehicleFuelEntry::query()
            ->where('company_id', $company->id)
            ->findOrFail($fuelEntry);

        $entry->delete();

        return back()->with('success', 'Fuel entry deleted.');
    }
}
