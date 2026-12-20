<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Http\Controllers\Controller;
use App\Models\Geofence;
use App\Models\Vehicle;
use App\Models\VehicleAlarm;
use App\Services\SystemLogService;
use App\Services\Tracking\TraccarService;
use App\Support\GeofenceWkt;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class GeofenceController extends Controller
{
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $geofences = $company->geofences()
            ->with('vehicles:id,license_plate,make,model')
            ->latest()
            ->get()
            ->map(fn (Geofence $geofence) => [
                'id' => $geofence->id,
                'name' => $geofence->name,
                'shape' => $geofence->shape,
                'centerLatitude' => $geofence->center_latitude,
                'centerLongitude' => $geofence->center_longitude,
                'radiusMeters' => $geofence->radius_meters,
                'polygon' => $geofence->polygon,
                'color' => $geofence->color,
                'ruleType' => $geofence->rule_type ?? Geofence::RULE_AUTHORIZED,
                'alertOnEnter' => (bool) $geofence->alert_on_enter,
                'alertOnExit' => (bool) $geofence->alert_on_exit,
                'alarmOnBreach' => (bool) $geofence->alarm_on_breach,
                'isActive' => (bool) $geofence->is_active,
                'synced' => $geofence->traccar_geofence_id !== null,
                'vehicleIds' => $geofence->vehicles->pluck('id')->values(),
                'vehicleRules' => $geofence->vehicles->mapWithKeys(fn (Vehicle $v) => [
                    (string) $v->id => $v->pivot->rule_type ?? '',
                ]),
                'vehicles' => $geofence->vehicles->map(fn (Vehicle $vehicle) => [
                    'id' => $vehicle->id,
                    'label' => $this->vehicleLabel($vehicle),
                    'ruleType' => $vehicle->pivot->rule_type,
                ]),
                'notifyEmail' => (bool) $geofence->notify_email,
                'notificationEmails' => $geofence->notification_emails ?? [],
            ]);

        $vehicleIds = $company->vehicles()->pluck('id');

        $recentEvents = VehicleAlarm::query()
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereIn('alarm_type', ['geofenceBreach', 'geofenceEnter', 'geofenceExit'])
            ->with(['vehicle:id,license_plate,make,model', 'geofence:id,name'])
            ->latest('gps_time')
            ->latest('id')
            ->limit(25)
            ->get()
            ->map(fn (VehicleAlarm $alarm) => [
                'id' => $alarm->id,
                'vehicleId' => $alarm->vehicle_id,
                'vehicleLabel' => $alarm->vehicle ? $this->vehicleLabel($alarm->vehicle) : "Vehicle #{$alarm->vehicle_id}",
                'geofenceId' => $alarm->geofence_id,
                'geofenceName' => $alarm->geofence?->name,
                'alarmType' => $alarm->alarm_type,
                'description' => $alarm->alarm_description ?? $alarm->description,
                'severity' => $alarm->severity(),
                'isBreach' => $alarm->isBreach(),
                'latitude' => $alarm->latitude ? (float) $alarm->latitude : null,
                'longitude' => $alarm->longitude ? (float) $alarm->longitude : null,
                'gpsTime' => $alarm->gps_time?->toIso8601String() ?? $alarm->created_at?->toIso8601String(),
                'acknowledgedAt' => $alarm->acknowledged_at?->toIso8601String(),
            ]);

        return Inertia::render('company/geofencing/index', [
            'geofences' => $geofences,
            'recentEvents' => $recentEvents,
            'vehicleOptions' => $company->vehicles()
                ->orderBy('license_plate')
                ->get(['id', 'license_plate', 'make', 'model'])
                ->map(fn (Vehicle $vehicle) => [
                    'id' => $vehicle->id,
                    'label' => $this->vehicleLabel($vehicle),
                ]),
        ]);
    }

    public function store(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $validated = $this->validateGeofence($request, $company->id);

        $geofence = new Geofence;
        $geofence->company_id = $company->id;
        $this->fillGeofence($geofence, $validated);
        $geofence->save();

        [$synced, $newlyLinkedToTraccar] = $this->syncToTraccar($geofence);
        $this->syncVehicles(
            $geofence,
            $validated['vehicle_ids'] ?? [],
            $validated['vehicle_rules'] ?? [],
            forceRelinkAll: $newlyLinkedToTraccar,
        );

        $systemLog->log(
            event: 'geofence.created',
            description: "Created geofence {$geofence->name} ({$geofence->rule_type}).",
            subject: $geofence,
            metadata: [
                // <-- REPLACES your existing metadata array here:
                'rule_type' => $geofence->rule_type,
                'notify_email' => (bool) $geofence->notify_email,
                'notification_emails' => $geofence->notification_emails ?? [],
                'vehicle_ids' => $validated['vehicle_ids'] ?? [],
                'vehicle_rules' => $validated['vehicle_rules'] ?? [],
            ],
            company: $company,
            request: $request,
        );

        $this->flashSyncResult($synced, 'Geofence created.');

        return back();
    }

    public function update(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $geofence = $company->geofences()->findOrFail((string) $request->route('geofence'));

        $validated = $this->validateGeofence($request, $company->id);
        $original = $geofence->toArray();

        $this->fillGeofence($geofence, $validated);
        $geofence->save();

        [$synced, $newlyLinkedToTraccar] = $this->syncToTraccar($geofence);
        $this->syncVehicles(
            $geofence,
            $validated['vehicle_ids'] ?? [],
            $validated['vehicle_rules'] ?? [],
            forceRelinkAll: $newlyLinkedToTraccar,
        );

        $systemLog->log(
            event: 'geofence.updated',
            description: "Updated geofence {$geofence->name}.",
            subject: $geofence,
            metadata: [
                'before' => $original,
                'changes' => $geofence->getChanges(),
                'vehicle_ids' => $validated['vehicle_ids'] ?? [],
                'vehicle_rules' => $validated['vehicle_rules'] ?? [],
            ],
            company: $company,
            request: $request,
        );

        $this->flashSyncResult($synced, 'Geofence updated.');

        return back();
    }

    public function destroy(Request $request, SystemLogService $systemLog): RedirectResponse
    {
        $company = $this->currentCompany($request);
        $geofence = $company->geofences()->findOrFail((string) $request->route('geofence'));

        $traccarGeofenceId = $geofence->traccar_geofence_id;

        $systemLog->log(
            event: 'geofence.deleted',
            description: "Deleted geofence {$geofence->name}.",
            subject: $geofence,
            metadata: [
                'name' => $geofence->name,
                'traccar_geofence_id' => $traccarGeofenceId,
            ],
            company: $company,
            request: $request,
        );

        $geofence->delete();

        if ($traccarGeofenceId) {
            try {
                app(TraccarService::class)->deleteGeofence($traccarGeofenceId);
            } catch (Throwable $e) {
                Log::warning('Failed to delete geofence on Traccar.', [
                    'geofence_id' => $geofence->id,
                    'traccar_geofence_id' => $traccarGeofenceId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Geofence removed.']);

        return back();
    }

    /** @return array<string, mixed> */
    protected function validateGeofence(Request $request, int $companyId): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'shape' => ['required', Rule::in(['circle', 'polygon'])],
            'color' => ['nullable', 'string', 'max:20'],
            'rule_type' => ['sometimes', Rule::in([Geofence::RULE_AUTHORIZED, Geofence::RULE_RESTRICTED, Geofence::RULE_MONITOR])],
            'alert_on_enter' => ['sometimes', 'boolean'],
            'alert_on_exit' => ['sometimes', 'boolean'],
            'alarm_on_breach' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'center_latitude' => ['required_if:shape,circle', 'nullable', 'numeric', 'between:-90,90'],
            'center_longitude' => ['required_if:shape,circle', 'nullable', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required_if:shape,circle', 'nullable', 'numeric', 'min:10'],
            'polygon' => ['required_if:shape,polygon', 'nullable', 'array', 'min:3'],
            'polygon.*' => ['array', 'size:2'],
            'polygon.*.0' => ['numeric', 'between:-90,90'],
            'polygon.*.1' => ['numeric', 'between:-180,180'],
            'vehicle_ids' => ['nullable', 'array'],
            'vehicle_ids.*' => ['integer', Rule::exists('vehicles', 'id')->where('company_id', $companyId)],
            'vehicle_rules' => ['nullable', 'array'],
            'vehicle_rules.*' => ['nullable', Rule::in(['', Geofence::RULE_AUTHORIZED, Geofence::RULE_RESTRICTED, Geofence::RULE_MONITOR])],
            'notify_email' => ['sometimes', 'boolean'],
            'notification_emails' => ['nullable', 'array', 'max:20'],
            'notification_emails.*' => ['email:rfc', 'max:255'],
        ]);
    }

    /** @param array<string, mixed> $validated */
    protected function fillGeofence(Geofence $geofence, array $validated): void
    {
        $geofence->name = $validated['name'];
        $geofence->shape = $validated['shape'];
        $geofence->center_latitude = $validated['center_latitude'] ?? null;
        $geofence->center_longitude = $validated['center_longitude'] ?? null;
        $geofence->radius_meters = $validated['radius_meters'] ?? null;
        $geofence->polygon = $validated['polygon'] ?? null;
        $geofence->color = $validated['color'] ?? null;
        $geofence->rule_type = $validated['rule_type'] ?? $geofence->rule_type ?? Geofence::RULE_AUTHORIZED;
        $geofence->alert_on_enter = array_key_exists('alert_on_enter', $validated) ? (bool) $validated['alert_on_enter'] : ($geofence->alert_on_enter ?? true);
        $geofence->alert_on_exit = array_key_exists('alert_on_exit', $validated) ? (bool) $validated['alert_on_exit'] : ($geofence->alert_on_exit ?? true);
        $geofence->alarm_on_breach = array_key_exists('alarm_on_breach', $validated) ? (bool) $validated['alarm_on_breach'] : ($geofence->alarm_on_breach ?? true);
        $geofence->is_active = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : ($geofence->is_active ?? true);
        $geofence->alarm_on_breach = array_key_exists('alarm_on_breach', $validated) ? (bool) $validated['alarm_on_breach'] : ($geofence->alarm_on_breach ?? true);
        $geofence->notify_email = array_key_exists('notify_email', $validated) ? (bool) $validated['notify_email'] : ($geofence->notify_email ?? false);

        if (array_key_exists('notification_emails', $validated)) {
            $cleanedEmails = collect($validated['notification_emails'] ?? [])
                ->map(fn ($email) => strtolower(trim((string) $email)))
                ->filter()
                ->unique()
                ->values()
                ->all();

            $geofence->notification_emails = $cleanedEmails !== [] ? $cleanedEmails : null;
        }

        $geofence->is_active = array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : ($geofence->is_active ?? true);
    }

    /**
     * @return array{0: bool, 1: bool} [synced, newlyCreatedOnTraccar]
     */
    protected function syncToTraccar(Geofence $geofence): array
    {
        $area = $geofence->shape === 'circle'
            ? GeofenceWkt::circle((float) $geofence->center_latitude, (float) $geofence->center_longitude, (float) $geofence->radius_meters)
            : GeofenceWkt::polygon($geofence->polygon ?? []);

        $traccar = app(TraccarService::class);

        try {
            if ($geofence->traccar_geofence_id) {
                $traccar->updateGeofence($geofence->traccar_geofence_id, $geofence->name, $area);

                return [true, false];
            }

            $created = $traccar->createGeofence($geofence->name, $area);
            $geofence->traccar_geofence_id = $created['id'];
            $geofence->save();

            return [true, true];
        } catch (Throwable $e) {
            Log::warning('Failed to sync geofence to Traccar.', [
                'geofence_id' => $geofence->id,
                'error' => $e->getMessage(),
            ]);

            return [false, false];
        }
    }

    /**
     * @param  array<int, int>  $vehicleIds
     * @param  array<string|int, string|null>  $vehicleRules
     */
    protected function syncVehicles(
        Geofence $geofence,
        array $vehicleIds,
        array $vehicleRules = [],
        bool $forceRelinkAll = false,
    ): void {
        $currentIds = $geofence->vehicles()->pluck('vehicles.id')->all();
        $added = array_diff($vehicleIds, $currentIds);
        $removed = array_diff($currentIds, $vehicleIds);

        $syncPayload = [];
        foreach ($vehicleIds as $vehicleId) {
            $override = $vehicleRules[$vehicleId] ?? $vehicleRules[(string) $vehicleId] ?? null;
            $syncPayload[$vehicleId] = [
                'rule_type' => ($override !== null && $override !== '') ? $override : null,
            ];
        }

        $geofence->vehicles()->sync($syncPayload);

        if (! $geofence->traccar_geofence_id) {
            return;
        }

        $toLink = $forceRelinkAll ? $vehicleIds : $added;

        if ($toLink === [] && $removed === []) {
            return;
        }

        $traccar = app(TraccarService::class);
        $vehicles = Vehicle::query()->whereIn('id', [...$toLink, ...$removed])->get()->keyBy('id');

        foreach ($toLink as $vehicleId) {
            $this->linkVehicleGeofence($traccar, $geofence, $vehicles->get($vehicleId));
        }

        foreach ($removed as $vehicleId) {
            $this->unlinkVehicleGeofence($traccar, $geofence, $vehicles->get($vehicleId));
        }
    }

    protected function resolveTraccarDeviceId(TraccarService $traccar, ?Vehicle $vehicle): ?int
    {
        if (! $vehicle) {
            return null;
        }

        if ($vehicle->traccar_device_id) {
            return (int) $vehicle->traccar_device_id;
        }

        if (! $vehicle->obd_device_imei) {
            return null;
        }

        $device = $traccar->findDeviceByImei($vehicle->obd_device_imei);

        return $device ? (int) $device['id'] : null;
    }

    protected function linkVehicleGeofence(TraccarService $traccar, Geofence $geofence, ?Vehicle $vehicle): void
    {
        if (! $geofence->traccar_geofence_id) {
            return;
        }

        try {
            $deviceId = $this->resolveTraccarDeviceId($traccar, $vehicle);
            if ($deviceId) {
                $traccar->linkGeofenceToDevice($geofence->traccar_geofence_id, $deviceId);
            }
        } catch (Throwable $e) {
            Log::warning('Failed to link vehicle to geofence on Traccar.', [
                'geofence_id' => $geofence->id,
                'vehicle_id' => $vehicle?->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function unlinkVehicleGeofence(TraccarService $traccar, Geofence $geofence, ?Vehicle $vehicle): void
    {
        if (! $geofence->traccar_geofence_id) {
            return;
        }

        try {
            $deviceId = $this->resolveTraccarDeviceId($traccar, $vehicle);
            if ($deviceId) {
                $traccar->unlinkGeofenceFromDevice($geofence->traccar_geofence_id, $deviceId);
            }
        } catch (Throwable $e) {
            Log::warning('Failed to unlink vehicle from geofence on Traccar.', [
                'geofence_id' => $geofence->id,
                'vehicle_id' => $vehicle?->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function flashSyncResult(bool $synced, string $successMessage): void
    {
        Inertia::flash('toast', $synced
            ? ['type' => 'success', 'message' => $successMessage]
            : ['type' => 'warning', 'message' => "{$successMessage} It could not sync to the tracking server yet, so it won't be enforced until this succeeds — try saving again shortly."]);
    }

    protected function vehicleLabel(Vehicle $vehicle): string
    {
        return trim(($vehicle->license_plate ?? '').' '.collect([$vehicle->make, $vehicle->model])->filter()->implode(' '));
    }
}
