<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GlobalMapController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = $request->input('company_id');

        $vehicles = Vehicle::query()
            ->with(['company:id,name,slug', 'trackerState'])
            ->whereHas('trackerState', fn ($q) => $q->whereNotNull('latitude')->whereNotNull('longitude'))
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->get()
            ->map(function (Vehicle $vehicle) {
                $state = $vehicle->trackerState;
                $isOnline = $state?->isOnline() ?? false;
                $speed = (float) ($state?->speed ?? 0);

                return [
                    'id' => $vehicle->id,
                    'companyId' => $vehicle->company_id,
                    'companyName' => $vehicle->company?->name ?? '—',
                    'name' => $vehicle->name,
                    'licensePlate' => $vehicle->license_plate,
                    'latitude' => (float) $state->latitude,
                    'longitude' => (float) $state->longitude,
                    'speed' => $speed,
                    'heading' => (float) ($state->heading ?? 0),
                    'ignitionOn' => (bool) ($state->ignition_on ?? false),
                    'isOnline' => $isOnline,
                    'isMoving' => $isOnline && $speed > 5,
                    'reportedAt' => $state->reported_at?->toIso8601String(),
                ];
            });

        return Inertia::render('admin/live-map', [
            'vehicles' => $vehicles,
            'companies' => Company::query()->select('id', 'name')->orderBy('name')->get(),
            'selectedCompanyId' => $companyId,
        ]);
    }
}