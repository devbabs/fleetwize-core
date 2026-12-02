<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleExpense;
use App\Models\Vendor;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    use ResolvesCompany;

    public const EXPENSE_TYPES = [
        'maintenance' => 'Maintenance & Servicing',
        'repairs' => 'Repairs & Breakdown',
        'insurance' => 'Insurance',
        'document_renewal' => 'Document & License Renewal',
        'parts_tires' => 'Parts & Tires',
        'tolls_permits' => 'Tolls & Permits',
        'fines' => 'Fines & Penalties',
        'other' => 'Other Operating Cost',
    ];

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $range = $request->string('range', '30d')->toString();
        if (! in_array($range, ['7d', '30d', '90d', 'all'], true)) {
            $range = '30d';
        }

        $vehicleId = $request->integer('vehicle_id') ?: null;
        $typeFilter = $request->string('type')->toString() ?: null;

        $startDate = match ($range) {
            '7d' => Carbon::today()->subDays(6),
            '30d' => Carbon::today()->subDays(29),
            '90d' => Carbon::today()->subDays(89),
            default => null,
        };

        $vehicles = Vehicle::query()
            ->where('company_id', $company->id)
            ->orderBy('license_plate')
            ->get(['id', 'license_plate', 'make', 'model']);

        $scopedVehicleIds = $vehicleId
            ? $vehicles->where('id', $vehicleId)->pluck('id')->all()
            : $vehicles->pluck('id')->all();

        // 1. Paginated Expenses Ledger
        $baseExpenseQuery = VehicleExpense::query()
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($typeFilter, fn ($q) => $q->where('expense_type', $typeFilter))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()));

        $expenses = (clone $baseExpenseQuery)
            ->with([
                'vehicle:id,license_plate,make,model',
                'vendor:id,name',
                'reporter:id,first_name,last_name',
            ])
            ->latest('date')
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (VehicleExpense $expense) => [
                'id' => $expense->id,
                'vehicleId' => $expense->vehicle_id,
                'vehicle' => $expense->vehicle?->license_plate ?? '—',
                'vehicleLabel' => trim("{$expense->vehicle?->make} {$expense->vehicle?->model}") ?: null,
                'vendor' => $expense->vendor?->name,
                'reportedBy' => $expense->reporter
                    ? trim("{$expense->reporter->first_name} {$expense->reporter->last_name}")
                    : null,
                'type' => $expense->expense_type,
                'typeLabel' => self::EXPENSE_TYPES[$expense->expense_type]
                    ?? ucwords(str_replace('_', ' ', $expense->expense_type)),
                'amount' => round((float) $expense->amount, 2),
                'date' => $expense->date?->toIso8601String(),
                'isRecurring' => $expense->is_recurring,
                'recurringFrequency' => $expense->recurring_frequency,
                'recurringEndDate' => $expense->recurring_end_date?->toDateString(),
                'notes' => $expense->notes,
            ]);

        // 2. Non-Fuel Operating Totals (filtered)
        $expenseTotals = DB::table('vehicle_expenses')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($typeFilter, fn ($q) => $q->where('expense_type', $typeFilter))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COUNT(*) as entries_count')
            ->first();

        $operatingAmount = round((float) ($expenseTotals->total_amount ?? 0), 2);
        $entriesCount = (int) ($expenseTotals->entries_count ?? 0);

        // 3. Companion Fuel Spend & Distance for Combined TCO & All-In Cost/km
        $fuelSpend = round((float) DB::table('vehicle_fuel_entries')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->selectRaw('COALESCE(SUM(litres * price_per_litre), 0) as fuel_total')
            ->value('fuel_total'), 2);

        $totalDistanceKm = round((float) DB::table('vehicle_trips')
            ->whereIn('vehicle_id', empty($scopedVehicleIds) ? [0] : $scopedVehicleIds)
            ->when($startDate, fn ($q) => $q->where('start_time', '>=', $startDate->copy()->startOfDay()))
            ->sum('distance_km'), 1);

        $combinedTco = round($operatingAmount + $fuelSpend, 2);
        $allInCostPerKm = ($combinedTco > 0 && $totalDistanceKm > 0)
            ? round($combinedTco / $totalDistanceKm, 2)
            : null;

        // 4. Active Recurring Commitments (normalized monthly estimate)
        $activeRecurring = VehicleExpense::query()
            ->where('company_id', $company->id)
            ->where('is_recurring', true)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->where(function ($q) {
                $q->whereNull('recurring_end_date')
                    ->orWhereDate('recurring_end_date', '>=', Carbon::today()->toDateString());
            })
            ->with('vehicle:id,license_plate')
            ->get();

        $monthlyRecurringEstimate = round($activeRecurring->sum(function (VehicleExpense $exp) {
            $amt = (float) $exp->amount;

            return match ($exp->recurring_frequency) {
                'daily' => $amt * 30,
                'weekly' => $amt * 4.33,
                'yearly' => $amt / 12,
                default => $amt, // monthly
            };
        }), 2);

        // 5. Category Breakdown Chart
        $categoryBreakdown = DB::table('vehicle_expenses')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->groupBy('expense_type')
            ->selectRaw('expense_type, COALESCE(SUM(amount), 0) as total, COUNT(*) as count')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'type' => $row->expense_type,
                'label' => self::EXPENSE_TYPES[$row->expense_type]
                    ?? ucwords(str_replace('_', ' ', $row->expense_type)),
                'total' => round((float) $row->total, 2),
                'count' => (int) $row->count,
            ])
            ->values();

        // 6. Per-Vehicle Total Cost of Ownership (Non-Fuel + Fuel + Distance)
        $expensesByVehicle = DB::table('vehicle_expenses')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($typeFilter, fn ($q) => $q->where('expense_type', $typeFilter))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->groupBy('vehicle_id')
            ->selectRaw('vehicle_id, COALESCE(SUM(amount), 0) as operating_spend, COUNT(*) as entries')
            ->get()
            ->keyBy('vehicle_id');

        $fuelByVehicle = DB::table('vehicle_fuel_entries')
            ->where('company_id', $company->id)
            ->when($vehicleId, fn ($q) => $q->where('vehicle_id', $vehicleId))
            ->when($startDate, fn ($q) => $q->whereDate('date', '>=', $startDate->toDateString()))
            ->groupBy('vehicle_id')
            ->selectRaw('vehicle_id, COALESCE(SUM(litres * price_per_litre), 0) as fuel_spend')
            ->get()
            ->keyBy('vehicle_id');

        $distanceByVehicle = DB::table('vehicle_trips')
            ->whereIn('vehicle_id', empty($scopedVehicleIds) ? [0] : $scopedVehicleIds)
            ->when($startDate, fn ($q) => $q->where('start_time', '>=', $startDate->copy()->startOfDay()))
            ->groupBy('vehicle_id')
            ->selectRaw('vehicle_id, COALESCE(SUM(distance_km), 0) as distance_km')
            ->get()
            ->keyBy('vehicle_id');

        $vehicleCostRanking = $vehicles
            ->when($vehicleId, fn ($col) => $col->where('id', $vehicleId))
            ->map(function (Vehicle $v) use ($expensesByVehicle, $fuelByVehicle, $distanceByVehicle) {
                $op = round((float) ($expensesByVehicle->get($v->id)?->operating_spend ?? 0), 2);
                $fuel = round((float) ($fuelByVehicle->get($v->id)?->fuel_spend ?? 0), 2);
                $dist = round((float) ($distanceByVehicle->get($v->id)?->distance_km ?? 0), 1);
                $total = round($op + $fuel, 2);

                return [
                    'id' => $v->id,
                    'plate' => $v->license_plate ?? "Vehicle #{$v->id}",
                    'label' => trim("{$v->make} {$v->model}") ?: '—',
                    'operatingSpend' => $op,
                    'fuelSpend' => $fuel,
                    'totalTco' => $total,
                    'distanceKm' => $dist,
                    'costPerKm' => ($total > 0 && $dist > 0) ? round($total / $dist, 2) : null,
                ];
            })
            ->filter(fn ($row) => $row['totalTco'] > 0)
            ->sortByDesc('totalTco')
            ->values();

        $vendors = Vendor::query()
            ->where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('company/expenses/index', [
            'expenses' => $expenses,
            'filters' => [
                'range' => $range,
                'vehicleId' => $vehicleId,
                'type' => $typeFilter,
            ],
            'expenseTypes' => collect(self::EXPENSE_TYPES)->map(fn ($label, $value) => [
                'value' => $value,
                'label' => $label,
            ])->values(),
            'vehicles' => $vehicles->map(fn (Vehicle $v) => [
                'id' => $v->id,
                'plate' => $v->license_plate ?? "Vehicle #{$v->id}",
                'label' => trim("{$v->make} {$v->model}"),
            ]),
            'vendors' => $vendors,
            'summary' => [
                'operatingAmount' => $operatingAmount,
                'fuelSpend' => $fuelSpend,
                'combinedTco' => $combinedTco,
                'allInCostPerKm' => $allInCostPerKm,
                'totalDistanceKm' => $totalDistanceKm,
                'entriesCount' => $entriesCount,
                'recurringCount' => $activeRecurring->count(),
                'monthlyRecurringEstimate' => $monthlyRecurringEstimate,
            ],
            'categoryBreakdown' => $categoryBreakdown,
            'vehicleCostRanking' => $vehicleCostRanking,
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
            'expense_type' => ['required', 'string', 'max:60'],
            'amount' => ['required', 'numeric', 'min:1', 'max:100000000'],
            'date' => ['required', 'date'],
            'is_recurring' => ['boolean'],
            'recurring_frequency' => [
                'nullable',
                Rule::requiredIf((bool) $request->boolean('is_recurring')),
                Rule::in(['daily', 'weekly', 'monthly', 'yearly']),
            ],
            'recurring_end_date' => ['nullable', 'date', 'after_or_equal:date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $isRecurring = (bool) ($validated['is_recurring'] ?? false);

        VehicleExpense::create([
            'company_id' => $company->id,
            'vehicle_id' => $validated['vehicle_id'],
            'vendor_id' => $validated['vendor_id'] ?? null,
            'reported_by' => $request->user()?->id,
            'expense_type' => $validated['expense_type'],
            'amount' => $validated['amount'],
            'date' => $validated['date'],
            'is_recurring' => $isRecurring,
            'recurring_frequency' => $isRecurring ? ($validated['recurring_frequency'] ?? 'monthly') : null,
            'recurring_end_date' => $isRecurring ? ($validated['recurring_end_date'] ?? null) : null,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', 'Expense logged successfully.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $expenseId = (int) $request->route('expense');

        $expense = VehicleExpense::query()
            ->where('company_id', $company->id)
            ->findOrFail($expenseId);

        $expense->delete();

        return back()->with('success', 'Expense entry removed.');
    }
}
