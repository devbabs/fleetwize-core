<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GlobalVehicleController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $companyId = $request->input('company_id');
        $status = $request->input('status');

        $vehicles = Vehicle::query()
            ->with(['company:id,name,slug', 'trackerState'])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('license_plate', 'like', "%{$search}%")
                        ->orWhere('name', 'like', "%{$search}%")
                        ->orWhere('vin', 'like', "%{$search}%")
                        ->orWhere('obd_device_imei', 'like', "%{$search}%");
                });
            })
            ->when($status === 'moving', function ($q) {
                $q->whereHas('trackerState', fn ($ts) => $ts
                    ->where('reported_at', '>', now()->subMinutes(5))
                    ->where('speed', '>', 5));
            })
            ->when($status === 'online', function ($q) {
                $q->whereHas('trackerState', fn ($ts) => $ts
                    ->where('reported_at', '>', now()->subMinutes(5)));
            })
            ->when($status === 'offline', function ($q) {
                $q->where(function ($sub) {
                    $sub->whereDoesntHave('trackerState')
                        ->orWhereHas('trackerState', fn ($ts) => $ts
                            ->whereNull('reported_at')
                            ->orWhere('reported_at', '<=', now()->subMinutes(5)));
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(function (Vehicle $vehicle) {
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
                    'companyId' => $vehicle->company_id,
                    'companyName' => $vehicle->company?->name ?? '—',
                    'name' => $vehicle->name,
                    'licensePlate' => $vehicle->license_plate,
                    'make' => $vehicle->make,
                    'model' => $vehicle->model,
                    'category' => $vehicle->category,
                    'vin' => $vehicle->vin,
                    'trackerImei' => $vehicle->obd_device_imei,
                    'traccarDeviceId' => $vehicle->traccar_device_id,
                    'connectivity' => $connectivity,
                    'speed' => $speed,
                    'batteryVoltage' => $state?->battery_voltage,
                    'reportedAt' => $state?->reported_at?->toIso8601String(),
                ];
            });

        $companies = Company::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        return Inertia::render('admin/vehicles/index', [
            'vehicles' => $vehicles,
            'companies' => $companies,
            'filters' => [
                'search' => $search,
                'company_id' => $companyId,
                'status' => $status,
            ],
        ]);
    }

    public function show(Vehicle $vehicle): Response
    {
        $vehicle->load([
            'company:id,name,slug',
            'trackerState',
            'trips' => fn ($q) => $q->latest('start_time')->limit(20),
            'faults' => fn ($q) => $q->latest('log_time')->limit(30),
            'alarms' => fn ($q) => $q->latest('gps_time')->limit(30),
            'documents.document',
            'serviceEntries' => fn ($q) => $q->latest('starts_at')->limit(10),
        ]);

        return Inertia::render('admin/vehicles/show', [
            'vehicle' => [
                'id' => $vehicle->id,
                'company' => $vehicle->company,
                'name' => $vehicle->name,
                'licensePlate' => $vehicle->license_plate,
                'make' => $vehicle->make,
                'model' => $vehicle->model,
                'year' => $vehicle->year,
                'category' => $vehicle->category,
                'status' => $vehicle->status,
                'mileage' => $vehicle->mileage,
                'vin' => $vehicle->vin,
                'trackerImei' => $vehicle->obd_device_imei,
                'trackerPhoneNumber' => $vehicle->tracker_phone_number,
                'traccarDeviceId' => $vehicle->traccar_device_id,
                'isOnline' => $vehicle->trackerState?->isOnline() ?? false,
                'liveState' => $vehicle->trackerState,
                'trips' => $vehicle->trips,
                'faults' => $vehicle->faults,
                'alarms' => $vehicle->alarms,
                'documents' => $vehicle->documents,
                'serviceEntries' => $vehicle->serviceEntries,
            ],
        ]);
    }
}