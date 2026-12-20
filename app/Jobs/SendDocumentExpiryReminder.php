<?php

namespace App\Jobs;

use App\Events\VehicleAlarmRecorded;
use App\Mail\DocumentExpiryReminderMail;
use App\Models\Geofence;
use App\Models\Vehicle;
use App\Models\VehicleAlarm;
use App\Models\VehicleDocument;
use App\Services\KudiSmsService;
use App\Services\Tracking\TraccarPayloadNormalizer;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Ingests Traccar's event.forward webhook — a separate mechanism from
 * position forward (see ProcessTrackerTelemetry), firing whenever Traccar
 * records an event (ignitionOn/Off, deviceMoving/Stopped, alarm, etc.).
 * Unlike tracker state, alarms are an append-only log, not a "latest
 * state" to overwrite — each event creates its own VehicleAlarm row.
 */
class SendDocumentExpiryReminder implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $vehicleDocumentId,
        public string $milestone,
        public int $daysRemaining,
    ) {}

    public function handle(KudiSmsService $sms): void
    {
        $doc = VehicleDocument::with([
            'vehicle.company',
            'vehicle.currentAssignment.companyUser.user',
            'vehicle.trackerState',
            'document',
        ])->find($this->vehicleDocumentId);

        if (! $doc || ! $doc->vehicle) {
            return;
        }

        $vehicle = $doc->vehicle;
        $docTitle = $doc->document?->title ?? 'Vehicle Document';
        $plate = $vehicle->license_plate ?? trim("{$vehicle->make} {$vehicle->model}") ?: "Vehicle #{$vehicle->id}";
        $expiryFormatted = Carbon::parse($doc->expires_at)->format('d M Y');
        $isExpired = $this->daysRemaining <= 0;

        $milestoneLabel = match ($this->milestone) {
            'expired' => 'EXPIRED',
            '3_days' => '3-Day Notice',
            '7_days' => '7-Day Notice',
            '14_days' => '14-Day Notice',
            '30_days' => '30-Day Notice',
            default => $this->milestone,
        };

        $alarmSummary = $isExpired
            ? "DOCUMENT EXPIRED — {$docTitle} expired on {$expiryFormatted}"
            : "DOCUMENT EXPIRING ({$milestoneLabel}) — {$docTitle} expires in {$this->daysRemaining} day(s) ({$expiryFormatted})";

        $alarm = VehicleAlarm::create([
            'vehicle_id' => $vehicle->id,
            'alarm_type' => $isExpired ? 'documentExpired' : 'documentExpiringSoon',
            'alarm_description' => $alarmSummary,
            'description' => "Milestone: {$this->milestone} | VehicleDocument #{$doc->id}",
            'latitude' => $vehicle->trackerState?->latitude,
            'longitude' => $vehicle->trackerState?->longitude,
            'gps_time' => now(),
        ]);

        try {
            broadcast(new VehicleAlarmRecorded($vehicle, $alarm));
        } catch (Throwable $e) {
            Log::warning('Failed to broadcast document expiry alarm.', [
                'vehicle_id' => $vehicle->id,
                'error' => $e->getMessage(),
            ]);
        }

        // 1. Resolve Admin / Fleet Manager recipients via company_users (where `role` lives)
        $managers = $vehicle->company?->companyUsers()
            ->where(function ($query) {
                $query->whereIn('role', ['admin', 'company_admin', 'fleet-manager', 'fleet_manager'])
                    ->orWhereHas('assignedRole', function ($roleQuery) {
                        $roleQuery->where('is_system', true)
                            ->orWhereIn('slug', [
                                'admin',
                                'company-admin',
                                'company_admin',
                                'fleet-manager',
                                'fleet_manager',
                            ]);
                    });
            })
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter() ?? collect();

        // 2. Include assigned driver for 7d, 3d, and expired milestones
        $includeDriver = in_array($this->milestone, ['7_days', '3_days', 'expired'], true);
        $driver = $includeDriver ? $vehicle->currentAssignment?->companyUser?->user : null;

        $recipients = $managers->when($driver, fn ($c) => $c->push($driver))->unique('id');

        // 3. Send Email to all recipients with an email address
        // 3. Send Email to all recipients with an email address
        $alertKey = "doc:{$doc->id}:{$this->milestone}:" . Carbon::parse($doc->expires_at)->toDateString();

        foreach ($recipients as $user) {
            if (empty($user->email)) {
                continue;
            }

            $emailKey = "alert-email-sent:{$alertKey}:" . sha1(strtolower(trim($user->email)));
            if (Cache::has($emailKey)) {
                continue;
            }

            Mail::to($user->email)->send(
                new DocumentExpiryReminderMail($doc, $this->daysRemaining, $this->milestone)
            );
            Cache::put($emailKey, true, now()->addDay());
        }

        // 4. Send SMS on 14_days, 7_days, 3_days, and expired (comma-separated in one call)
        if ($this->milestone !== '30_days') {
            $phones = $recipients->pluck('phone')->filter()->all();

            $statusText = $isExpired
                ? "EXPIRED on {$expiryFormatted}"
                : "expires in {$this->daysRemaining} day(s) ({$expiryFormatted})";

            $smsBody = "Fleetwize Alert: {$docTitle} for {$plate} {$statusText}. Please renew promptly.";

            $sms->send($phones, $smsBody);
        }
    }
}
