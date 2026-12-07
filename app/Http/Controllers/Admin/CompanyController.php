<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use App\Models\SystemLog;
use App\Models\Vehicle;
use App\Models\VehicleAlarm;
use App\Models\VehicleFault;
use App\Models\VehicleFuelEntry;
use App\Models\VehicleServiceEntry;
use App\Models\VehicleTrackerState;
use App\Services\SystemLogService;
use Illuminate\Support\Facades\DB;

class CompanyController extends Controller
{
    public function index(Request $request): Response
    {
        $companies = Company::query()
            ->withCount(['vehicles', 'companyUsers'])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Company $company) => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'email' => $company->email,
                'phone' => $company->phone,
                'vehiclesCount' => $company->vehicles_count,
                'usersCount' => $company->company_users_count,
                'createdAt' => $company->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/companies/index', [
            'companies' => $companies,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url', 'max:255'],
            'admin_first_name' => ['required', 'string', 'max:100'],
            'admin_last_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'admin_password' => ['required', 'string', 'min:8'],
        ]);

        $company = new Company;
        $company->fill([
            'name' => $validated['name'],
            'email' => $validated['email'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'website' => $validated['website'] ?? null,
            'slug' => $this->uniqueSlug($validated['name']),
        ]);
        $company->save();

        $admin = new User;
        $admin->first_name = $validated['admin_first_name'];
        $admin->last_name = $validated['admin_last_name'];
        $admin->email = $validated['admin_email'];
        $admin->password = $validated['admin_password'];
        $admin->email_verified_at = now();
        $admin->save();

        $companyUser = new CompanyUser;
        $companyUser->user_id = $admin->id;
        $companyUser->company_id = $company->id;
        $companyUser->role = 'admin';
        $companyUser->is_contact_person = true;
        $companyUser->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$company->name} created."]);

        return back();
    }

    public function update(Request $request): RedirectResponse
    {
        $company = Company::query()->findOrFail((string) $request->route('company'));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url', 'max:255'],
        ]);

        $company->fill($validated)->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Company updated.']);

        return back();
    }

    public function destroy(Request $request): RedirectResponse
    {
        $company = Company::query()->findOrFail((string) $request->route('company'));
        $company->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Company removed.']);

        return back();
    }

    protected function uniqueSlug(string $name): string
    {
        $base = Str::slug($name);
        $slug = $base;
        $suffix = 1;

        while (Company::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    public function show(Company $company): Response
    {
        $vehicleIds = $company->vehicles()->pluck('id');

        $movingCount = $vehicleIds->isEmpty() ? 0 : VehicleTrackerState::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->where('reported_at', '>', now()->subMinutes(5))
            ->where('speed', '>', 5)
            ->count();

        $openAlarmsCount = $vehicleIds->isEmpty() ? 0 : VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('acknowledged_at')
            ->count();

        $openFaultsCount = $vehicleIds->isEmpty() ? 0 : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereNull('cleared_at')
            ->count();

        $fuel30d = VehicleFuelEntry::query()
            ->where('company_id', $company->id)
            ->where('date', '>=', now()->subDays(30))
            ->selectRaw('COALESCE(SUM(litres), 0) as total_litres, COALESCE(SUM(litres * price_per_litre), 0) as total_cost')
            ->first();

        $vehicles = $company->vehicles()
            ->with('trackerState')
            ->orderBy('license_plate')
            ->get()
            ->map(function (Vehicle $vehicle) {
                $state = $vehicle->trackerState;
                $isOnline = $state?->isOnline() ?? false;
                $speed = (float) ($state?->speed ?? 0);

                $connectivity = 'Offline';
                if ($isOnline && $speed > 5) {
                    $connectivity = 'Moving';
                } elseif ($isOnline && ($state?->ignition_on ?? false)) {
                    $connectivity = 'Online - Idle';
                } elseif ($isOnline) {
                    $connectivity = 'Idle';
                }

                return [
                    'id' => $vehicle->id,
                    'name' => $vehicle->name,
                    'licensePlate' => $vehicle->license_plate,
                    'make' => $vehicle->make,
                    'model' => $vehicle->model,
                    'category' => $vehicle->category,
                    'vin' => $vehicle->vin,
                    'trackerImei' => $vehicle->obd_device_imei,
                    'trackerPhoneNumber' => $vehicle->tracker_phone_number,
                    'connectivity' => $connectivity,
                    'speed' => $speed,
                    'batteryVoltage' => $state?->battery_voltage,
                    'reportedAt' => $state?->reported_at?->toIso8601String(),
                ];
            });

        $recentAlarms = $vehicleIds->isEmpty() ? collect() : VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->with('vehicle:id,license_plate')
            ->latest('gps_time')
            ->limit(25)
            ->get()
            ->map(fn (VehicleAlarm $alarm) => [
                'id' => $alarm->id,
                'vehicle' => $alarm->vehicle?->license_plate ?? '—',
                'eventType' => $alarm->alarm_type,
                'description' => $alarm->alarm_description ?? $alarm->description,
                'logTime' => $alarm->gps_time?->toIso8601String(),
                'acknowledgedAt' => $alarm->acknowledged_at?->toIso8601String(),
            ]);

        $recentFaults = $vehicleIds->isEmpty() ? collect() : VehicleFault::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->with('vehicle:id,license_plate')
            ->latest('log_time')
            ->limit(25)
            ->get()
            ->map(fn (VehicleFault $fault) => [
                'id' => $fault->id,
                'vehicle' => $fault->vehicle?->license_plate ?? '—',
                'code' => $fault->obd_code,
                'meaning' => $fault->meaning,
                'severity' => $fault->severity,
                'logTime' => $fault->log_time?->toIso8601String(),
                'clearedAt' => $fault->cleared_at?->toIso8601String(),
            ]);

        $recentFuel = VehicleFuelEntry::query()
            ->where('company_id', $company->id)
            ->with('vehicle:id,license_plate')
            ->latest('date')
            ->limit(20)
            ->get()
            ->map(fn (VehicleFuelEntry $entry) => [
                'id' => $entry->id,
                'vehicle' => $entry->vehicle?->license_plate ?? '—',
                'date' => $entry->date?->toDateString(),
                'litres' => (float) $entry->litres,
                'totalCost' => round((float) ($entry->litres * $entry->price_per_litre), 2),
            ]);

        $upcomingService = VehicleServiceEntry::query()
            ->where('company_id', $company->id)
            ->with('vehicle:id,license_plate')
            ->latest('starts_at')
            ->limit(15)
            ->get()
            ->map(fn (VehicleServiceEntry $service) => [
                'id' => $service->id,
                'vehicle' => $service->vehicle?->license_plate ?? '—',
                'title' => $service->title ?? $service->service_type ?? 'Scheduled Service',
                'startsAt' => $service->starts_at?->toDateString(),
                'status' => $service->status ?? 'scheduled',
            ]);

        $staff = CompanyUser::query()
            ->where('company_id', $company->id)
            ->with(['user:id,first_name,last_name,email', 'assignedRole:id,name,slug'])
            ->get()
            ->map(fn (CompanyUser $member) => [
                'id' => $member->id,
                'name' => trim(($member->user?->first_name ?? '') . ' ' . ($member->user?->last_name ?? '')) ?: '—',
                'email' => $member->user?->email ?? '—',
                'role' => $member->assignedRole?->name ?? $member->role ?? 'Member',
                'isContactPerson' => (bool) $member->is_contact_person,
            ]);

        $auditLogs = SystemLog::query()
            ->where('company_id', $company->id)
            ->with('user:id,email')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (SystemLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'description' => $log->description,
                'actor' => $log->user?->email ?? 'System',
                'createdAt' => $log->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/companies/show', [
            'company' => [
                'id' => $company->id,
                'name' => $company->name,
                'slug' => $company->slug,
                'email' => $company->email,
                'phone' => $company->phone,
                'website' => $company->website,
                'isActive' => (bool) ($company->is_active ?? true),
                'createdAt' => $company->created_at?->toDateString(),
                'portalUrl' => request()->getScheme() . "://{$company->slug}." . config('app.tenant_domain', 'fleetwize.io') . '/overview',
            ],
            'stats' => [
                'totalVehicles' => $vehicleIds->count(),
                'movingNow' => $movingCount,
                'openAlarms' => $openAlarmsCount,
                'openFaults' => $openFaultsCount,
                'fuelCost30d' => round((float) ($fuel30d->total_cost ?? 0), 2),
                'fuelLitres30d' => round((float) ($fuel30d->total_litres ?? 0), 1),
                'staffCount' => $staff->count(),
            ],
            'vehicles' => $vehicles,
            'alarms' => $recentAlarms,
            'faults' => $recentFaults,
            'fuelEntries' => $recentFuel,
            'serviceEntries' => $upcomingService,
            'staff' => $staff,
            'auditLogs' => $auditLogs,
        ]);
    }

    public function toggleStatus(Request $request, Company $company, SystemLogService $systemLog): RedirectResponse
    {
        $nextState = ! (bool) ($company->is_active ?? true);
        $company->update(['is_active' => $nextState]);

        $systemLog->log(
            event: $nextState ? 'admin.company_activated' : 'admin.company_suspended',
            description: ($nextState ? 'Activated' : 'Suspended') . " company {$company->name}.",
            subject: $company,
            company: $company,
            request: $request,
            category: 'admin',
            severity: $nextState ? 'info' : 'warning',
        );

        return back()->with('success', $nextState ? 'Company activated.' : 'Company suspended.');
    }
}
