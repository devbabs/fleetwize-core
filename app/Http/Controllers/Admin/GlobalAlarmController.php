<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\VehicleAlarm;
use App\Services\SystemLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class GlobalAlarmController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = $request->input('company_id');
        $alarmType = $request->input('alarm_type');
        $status = $request->input('status', 'open');

        $alarms = VehicleAlarm::query()
            ->with(['vehicle:id,company_id,license_plate,make,model', 'vehicle.company:id,name,slug'])
            ->when($companyId, fn ($q) => $q->whereHas('vehicle', fn ($v) => $v->where('company_id', $companyId)))
            ->when($alarmType, fn ($q) => $q->where('alarm_type', $alarmType))
            ->when($status === 'open', fn ($q) => $q->whereNull('acknowledged_at'))
            ->when($status === 'acknowledged', fn ($q) => $q->whereNotNull('acknowledged_at'))
            ->latest('gps_time')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (VehicleAlarm $alarm) => [
                'id' => $alarm->id,
                'companyId' => $alarm->vehicle?->company_id,
                'companyName' => $alarm->vehicle?->company?->name ?? '—',
                'vehicleId' => $alarm->vehicle_id,
                'vehicle' => $alarm->vehicle?->license_plate ?? '—',
                'eventType' => $alarm->alarm_type,
                'alarm' => $alarm->alarm_type === 'alarm' ? $alarm->alarm_description : null,
                'description' => $alarm->alarm_description ?? $alarm->description,
                'severity' => method_exists($alarm, 'severity') ? $alarm->severity() : 'warning',
                'logTime' => $alarm->gps_time?->toIso8601String() ?? $alarm->created_at?->toIso8601String(),
                'acknowledgedAt' => $alarm->acknowledged_at?->toIso8601String(),
            ]);

        $companies = Company::query()->select('id', 'name')->orderBy('name')->get();
        $alarmTypes = VehicleAlarm::query()
            ->whereNotNull('alarm_type')
            ->distinct()
            ->orderBy('alarm_type')
            ->pluck('alarm_type');

        return Inertia::render('admin/alarms/index', [
            'alarms' => $alarms,
            'companies' => $companies,
            'alarmTypes' => $alarmTypes,
            'filters' => [
                'company_id' => $companyId,
                'alarm_type' => $alarmType,
                'status' => $status,
            ],
        ]);
    }

    public function acknowledge(Request $request, VehicleAlarm $alarm, SystemLogService $systemLog): RedirectResponse
    {
        $alarm->acknowledged_at = now();
        $alarm->save();

        $company = $alarm->vehicle?->company;

        $systemLog->log(
            event: 'admin.alarm_acknowledged',
            description: "Platform admin acknowledged {$alarm->alarm_type} for vehicle #{$alarm->vehicle_id}.",
            subject: $alarm,
            metadata: [
                'alarm_id' => $alarm->id,
                'alarm_type' => $alarm->alarm_type,
                'vehicle_id' => $alarm->vehicle_id,
            ],
            company: $company,
            request: $request,
            category: 'admin',
            severity: 'info',
        );

        return back()->with('success', 'Alarm acknowledged.');
    }
}