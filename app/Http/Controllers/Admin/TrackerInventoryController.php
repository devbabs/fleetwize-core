<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Tracker;
use App\Services\SystemLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TrackerInventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status');
        $companyId = $request->input('company_id');

        $trackers = Tracker::query()
            ->with([
                'company:id,name,slug',
                'vehicle:id,license_plate,make,model',
            ])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('imei', 'like', "%{$search}%")
                        ->orWhere('sim_number', 'like', "%{$search}%")
                        ->orWhere('serial_number', 'like', "%{$search}%")
                        ->orWhere('model', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (Tracker $tracker) => [
                'id' => $tracker->id,
                'imei' => $tracker->imei,
                'serialNumber' => $tracker->serial_number,
                'model' => $tracker->model,
                'protocol' => $tracker->protocol,
                'simNumber' => $tracker->sim_number,
                'simIccid' => $tracker->sim_iccid,
                'simProvider' => $tracker->sim_provider,
                'firmwareVersion' => $tracker->firmware_version,
                'status' => $tracker->status,
                'companyId' => $tracker->company_id,
                'companyName' => $tracker->company?->name,
                'agentId' => $tracker->agent_id,
                'vehicleId' => $tracker->vehicle_id,
                'vehiclePlate' => $tracker->vehicle?->license_plate,
                'notes' => $tracker->notes,
                'assignedAt' => $tracker->assigned_at?->toDateString(),
            ]);

        $counts = Tracker::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $companies = Company::query()->select('id', 'name')->orderBy('name')->get();

        $agents = class_exists(\App\Models\Agent::class)
            ? \App\Models\Agent::query()->get()->map(fn ($a) => [
                'id' => $a->id,
                'name' => $a->name ?? trim(($a->first_name ?? '') . ' ' . ($a->last_name ?? '')) ?: "Agent #{$a->id}",
            ])
            : collect();

        return Inertia::render('admin/trackers/index', [
            'trackers' => $trackers,
            'summary' => [
                'total' => (int) $counts->sum(),
                'inStock' => (int) ($counts[Tracker::STATUS_IN_STOCK] ?? 0),
                'assigned' => (int) ($counts[Tracker::STATUS_ASSIGNED] ?? 0),
                'installed' => (int) ($counts[Tracker::STATUS_INSTALLED] ?? 0),
                'faulty' => (int) ($counts[Tracker::STATUS_FAULTY] ?? 0),
            ],
            'companies' => $companies,
            'agents' => $agents,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'company_id' => $companyId,
            ],
        ]);
    }

    public function store(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $validated = $request->validate([
            'imei' => ['required', 'string', 'max:32', 'unique:trackers,imei'],
            'serial_number' => ['nullable', 'string', 'max:64'],
            'model' => ['required', 'string', 'max:64'],
            'protocol' => ['nullable', 'string', 'max:32'],
            'sim_number' => ['nullable', 'string', 'max:32'],
            'sim_iccid' => ['nullable', 'string', 'max:32'],
            'sim_provider' => ['nullable', 'string', 'max:32'],
            'firmware_version' => ['nullable', 'string', 'max:64'],
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'agent_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $isAssigned = ! empty($validated['company_id']) || ! empty($validated['agent_id']);

        $tracker = Tracker::create([
            ...$validated,
            'status' => $isAssigned ? Tracker::STATUS_ASSIGNED : Tracker::STATUS_IN_STOCK,
            'assigned_at' => $isAssigned ? now() : null,
        ]);

        $systemLog->log(
            event: 'admin.tracker_registered',
            description: "Registered tracker IMEI {$tracker->imei} ({$tracker->model}).",
            subject: $tracker,
            company: $tracker->company,
            request: $request,
            category: 'admin',
            severity: 'info',
        );

        return back()->with('success', "Tracker {$tracker->imei} added to inventory.");
    }

    public function import(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if (! $handle) {
            return back()->withErrors(['file' => 'Unable to read uploaded CSV file.']);
        }

        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);
            return back()->withErrors(['file' => 'CSV file is empty.']);
        }

        $columns = array_map(fn ($col) => strtolower(trim((string) $col)), $header);
        $created = 0;
        $skipped = 0;

        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) !== count($columns)) {
                $skipped++;
                continue;
            }

            $data = array_combine($columns, array_map('trim', $row));
            $imei = $data['imei'] ?? '';

            if ($imei === '' || Tracker::where('imei', $imei)->exists()) {
                $skipped++;
                continue;
            }

            Tracker::create([
                'imei' => $imei,
                'model' => ($data['model'] ?? '') !== '' ? $data['model'] : 'Teltonika FMC150',
                'protocol' => ($data['protocol'] ?? '') !== '' ? $data['protocol'] : 'teltonika',
                'sim_number' => $data['sim_number'] ?? null,
                'sim_iccid' => $data['sim_iccid'] ?? null,
                'sim_provider' => ($data['sim_provider'] ?? '') !== '' ? $data['sim_provider'] : 'MTN',
                'serial_number' => $data['serial_number'] ?? null,
                'firmware_version' => $data['firmware_version'] ?? null,
                'status' => Tracker::STATUS_IN_STOCK,
            ]);

            $created++;
        }

        fclose($handle);

        $systemLog->log(
            event: 'admin.trackers_imported',
            description: "Bulk imported {$created} trackers ({$skipped} skipped).",
            request: $request,
            category: 'admin',
            severity: 'info',
        );

        return back()->with('success', "Imported {$created} trackers ({$skipped} duplicates/invalid rows skipped).");
    }

    public function assign(Request $request, Tracker $tracker, SystemLogService $systemLog): RedirectResponse
    {
        if ($tracker->status === Tracker::STATUS_INSTALLED && $tracker->vehicle_id) {
            return back()->withErrors([
                'assign' => 'Detach this tracker from its active vehicle before reassigning.',
            ]);
        }

        $validated = $request->validate([
            'company_id' => ['nullable', 'integer', 'exists:companies,id'],
            'agent_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $hasTarget = ! empty($validated['company_id']) || ! empty($validated['agent_id']);

        $tracker->update([
            'company_id' => $validated['company_id'] ?? null,
            'agent_id' => $validated['agent_id'] ?? null,
            'notes' => $validated['notes'] ?? $tracker->notes,
            'status' => $hasTarget ? Tracker::STATUS_ASSIGNED : Tracker::STATUS_IN_STOCK,
            'assigned_at' => $hasTarget ? now() : null,
        ]);

        $systemLog->log(
            event: 'admin.tracker_assigned',
            description: $hasTarget
                ? "Assigned tracker {$tracker->imei} to company #{$tracker->company_id}."
                : "Returned tracker {$tracker->imei} to unassigned stock.",
            subject: $tracker,
            company: $tracker->company,
            request: $request,
            category: 'admin',
            severity: 'info',
        );

        return back()->with('success', 'Tracker assignment updated.');
    }

    public function updateStatus(Request $request, Tracker $tracker, SystemLogService $systemLog): RedirectResponse
    {
        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    Tracker::STATUS_IN_STOCK,
                    Tracker::STATUS_FAULTY,
                    Tracker::STATUS_RETIRED,
                ]),
            ],
        ]);

        if ($tracker->status === Tracker::STATUS_INSTALLED && $tracker->vehicle_id) {
            return back()->withErrors([
                'status' => 'Detach this tracker from its vehicle before changing inventory state.',
            ]);
        }

        $tracker->update([
            'status' => $validated['status'],
            'company_id' => $validated['status'] === Tracker::STATUS_IN_STOCK ? null : $tracker->company_id,
            'agent_id' => $validated['status'] === Tracker::STATUS_IN_STOCK ? null : $tracker->agent_id,
        ]);

        $systemLog->log(
            event: 'admin.tracker_status_changed',
            description: "Marked tracker {$tracker->imei} as {$validated['status']}.",
            subject: $tracker,
            request: $request,
            category: 'admin',
            severity: 'warning',
        );

        return back()->with('success', 'Tracker status updated.');
    }

    public function destroy(Request $request, Tracker $tracker, SystemLogService $systemLog): RedirectResponse
    {
        if ($tracker->vehicle_id || $tracker->status === Tracker::STATUS_INSTALLED) {
            return back()->withErrors([
                'delete' => 'Installed trackers cannot be deleted while bound to a vehicle.',
            ]);
        }

        $imei = $tracker->imei;
        $tracker->delete();

        $systemLog->log(
            event: 'admin.tracker_deleted',
            description: "Deleted tracker {$imei} from inventory.",
            request: $request,
            category: 'admin',
            severity: 'warning',
        );

        return back()->with('success', "Tracker {$imei} removed.");
    }
}
