<?php

namespace App\Jobs;

use App\Events\VehicleAlarmRecorded;
use App\Models\Geofence;
use App\Models\Vehicle;
use App\Models\VehicleAlarm;
use App\Services\SystemLogService;
use App\Services\Tracking\TraccarPayloadNormalizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ingests Traccar's event.forward webhook — a separate mechanism from
 * position forward (see ProcessTrackerTelemetry), firing whenever Traccar
 * records an event (ignitionOn/Off, deviceMoving/Stopped, alarm, etc.).
 * Unlike tracker state, alarms are an append-only log, not a "latest
 * state" to overwrite — each event creates its own VehicleAlarm row.
 */
class ProcessTrackerEvent implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $device
     */
    public function __construct(
        public array $event,
        public array $device,
    ) {}

    public function handle(): void
    {
        $imei = TraccarPayloadNormalizer::imei($this->device);

        if (! $imei) {
            Log::warning('Tracker event received with no device uniqueId (IMEI).', ['device' => $this->device]);

            return;
        }

        $vehicle = Vehicle::query()
            ->with('trackerState')
            ->where('obd_device_imei', $imei)
            ->first();

        if (! $vehicle) {
            Log::warning("Tracker event received for an IMEI with no matching vehicle: {$imei}");

            return;
        }

        $normalized = TraccarPayloadNormalizer::normalizeEvent($this->event, $this->device);
        $resolved = $this->applyGeofenceRules($vehicle, $normalized);

        // Null means the geofence is paused or entry/exit alerts are muted for this vehicle
        if ($resolved === null) {
            return;
        }

        $alarm = VehicleAlarm::query()->create([
            'vehicle_id' => $vehicle->id,
            ...$resolved,
        ]);

        // Log critical breaches to the company audit trail
        if ($alarm->isBreach()) {
            try {
                app(SystemLogService::class)->log(
                    event: 'geofence.breach',
                    description: "{$vehicle->license_plate}: {$alarm->alarm_description}",
                    subject: $alarm->geofence ?? $vehicle,
                    metadata: [
                        'vehicle_id' => $vehicle->id,
                        'geofence_id' => $alarm->geofence_id,
                        'alarm_id' => $alarm->id,
                        'latitude' => $alarm->latitude,
                        'longitude' => $alarm->longitude,
                    ],
                    company: $vehicle->company,
                    category: 'geofence',
                    severity: 'critical',
                );
            } catch (Throwable $e) {
                Log::warning('Failed to write geofence breach audit log.', ['error' => $e->getMessage()]);
            }

            // Dispatch breach email only when enabled on this geofence
            if ($alarm->geofence?->notify_email) {
                SendGeofenceBreachEmail::dispatch($alarm->id);
            }
        }

        try {
            broadcast(new VehicleAlarmRecorded($vehicle, $alarm));
        } catch (Throwable $e) {
            Log::warning('Failed to broadcast vehicle alarm.', [
                'vehicle_id' => $vehicle->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Evaluates geofence entry/exit rules and escalates violations to `geofenceBreach`.
     * Returns null when the event should be muted (inactive fence or disabled alert).
     *
     * @param  array<string, mixed>  $alarmData
     * @return array<string, mixed>|null
     */
    protected function applyGeofenceRules(Vehicle $vehicle, array $alarmData): ?array
    {
        $rawType = $alarmData['alarm_type'] ?? null;

        if (! in_array($rawType, ['geofenceEnter', 'geofenceExit'], true)) {
            return $alarmData;
        }

        // Traccar 6.x sends geofenceId at top level; older versions nest it under attributes
        $traccarGeofenceId = (int) ($this->event['geofenceId'] ?? $this->event['attributes']['geofenceId'] ?? 0);

        $geofence = $traccarGeofenceId > 0
            ? Geofence::query()
                ->where('company_id', $vehicle->company_id)
                ->where('traccar_geofence_id', $traccarGeofenceId)
                ->first()
            : null;

        // Populate coordinates from event attributes or fall back to live tracker state
        $alarmData['latitude'] ??= $this->event['attributes']['latitude'] ?? $vehicle->trackerState?->latitude;
        $alarmData['longitude'] ??= $this->event['attributes']['longitude'] ?? $vehicle->trackerState?->longitude;

        if (! $geofence) {
            return $alarmData;
        }

        if (! $geofence->is_active) {
            return null;
        }

        $pivot = DB::table('vehicle_geofences')
            ->where('vehicle_id', $vehicle->id)
            ->where('geofence_id', $geofence->id)
            ->first();

        $effectiveRule = $pivot?->rule_type ?? $geofence->rule_type ?? Geofence::RULE_AUTHORIZED;
        $alertOnEnter = $pivot?->alert_on_enter !== null ? (bool) $pivot->alert_on_enter : (bool) $geofence->alert_on_enter;
        $alertOnExit = $pivot?->alert_on_exit !== null ? (bool) $pivot->alert_on_exit : (bool) $geofence->alert_on_exit;
        $alarmOnBreach = $pivot?->alarm_on_breach !== null ? (bool) $pivot->alarm_on_breach : (bool) $geofence->alarm_on_breach;

        $isBreach = $geofence->isBreach($rawType, $effectiveRule);

        $alarmData['geofence_id'] = $geofence->id;

        if ($isBreach && $alarmOnBreach) {
            $reason = $rawType === 'geofenceExit'
                ? "Exited authorized zone: {$geofence->name}"
                : "Entered restricted zone: {$geofence->name}";

            $alarmData['alarm_type'] = 'geofenceBreach';
            $alarmData['alarm_description'] = "GEOFENCE BREACH — {$reason}";
            $alarmData['description'] = "Rule: {$effectiveRule} | Direction: {$rawType}";

            return $alarmData;
        }

        // Not escalated as a breach -> check whether entry/exit alerts are enabled
        $shouldAlert = ($rawType === 'geofenceEnter' && $alertOnEnter)
            || ($rawType === 'geofenceExit' && $alertOnExit);

        if (! $shouldAlert) {
            return null;
        }

        $action = $rawType === 'geofenceEnter' ? 'Entered' : 'Exited';
        $alarmData['alarm_description'] = "{$action} geofence: {$geofence->name}";
        $alarmData['description'] = "Rule: {$effectiveRule} | Direction: {$rawType}";

        return $alarmData;
    }
}
