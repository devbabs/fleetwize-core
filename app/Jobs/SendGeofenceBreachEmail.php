<?php

namespace App\Jobs;

use App\Mail\GeofenceBreachMail;
use App\Models\VehicleAlarm;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendGeofenceBreachEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $alarmId,
    ) {}

    public function handle(): void
    {
        $alarm = VehicleAlarm::query()
            ->with(['vehicle.company', 'geofence'])
            ->find($this->alarmId);

        if (! $alarm || ! $alarm->vehicle || ! $alarm->geofence) {
            return;
        }

        $geofence = $alarm->geofence;

        // Re-check toggles in case the zone was paused or emails were disabled while queued
        if (! $alarm->isBreach() || ! $geofence->is_active || ! $geofence->notify_email) {
            return;
        }

        $recipients = $this->resolveRecipientEmails($alarm);

        if ($recipients === []) {
            Log::info('Geofence breach email skipped — no recipients resolved.', [
                'alarm_id' => $alarm->id,
                'geofence_id' => $geofence->id,
            ]);

            return;
        }

        foreach ($recipients as $email) {
            $sentKey = 'geofence-breach-email-sent:' . $alarm->id . ':' . sha1($email);

            if (Cache::has($sentKey)) {
                continue;
            }

            try {
                Mail::to($email)->send(new GeofenceBreachMail($alarm));
                Cache::put($sentKey, true, now()->addDay());
            } catch (Throwable $e) {
                Log::error('Failed to send geofence breach email.', [
                    'alarm_id' => $alarm->id,
                    'geofence_id' => $geofence->id,
                    'recipient' => $email,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Uses custom per-geofence emails when configured; otherwise falls back to
     * Company Admins and Fleet Managers (legacy role or RBAC assignedRole).
     *
     * @return list<string>
     */
    protected function resolveRecipientEmails(VehicleAlarm $alarm): array
    {
        $custom = collect($alarm->geofence?->notification_emails ?? [])
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();

        if ($custom !== []) {
            return $custom;
        }

        $company = $alarm->vehicle?->company;

        if (! $company) {
            return [];
        }

        return $company->companyUsers()
            ->where(function ($query) {
                $query->whereIn('role', ['admin', 'company_admin', 'fleet-manager', 'fleet_manager'])
                    ->orWhereHas('assignedRole', function ($roleQuery) {
                        $roleQuery->where('is_system', true)
                            ->orWhereIn('slug', ['admin', 'company-admin', 'company_admin', 'fleet-manager', 'fleet_manager']);
                    });
            })
            ->with('user:id,email')
            ->get()
            ->pluck('user.email')
            ->map(fn ($email) => strtolower(trim((string) $email)))
            ->filter(fn (string $email) => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }
}