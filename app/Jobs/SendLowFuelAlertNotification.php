<?php

namespace App\Jobs;

use App\Mail\LowFuelAlertMail;
use App\Models\VehicleAlarm;
use App\Services\KudiSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SendLowFuelAlertNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $vehicleAlarmId,
        public float $fuelLitres,
        public ?int $fuelPercent = null,
    ) {}


    public function handle(KudiSmsService $sms): void
    {
        $alarm = VehicleAlarm::with([
            'vehicle.company',
            'vehicle.currentAssignment.companyUser.user',
            'vehicle.trackerState',
        ])->find($this->vehicleAlarmId);

        if (! $alarm || ! $alarm->vehicle) {
            return;
        }

        $vehicle = $alarm->vehicle;
        $plate = $vehicle->license_plate
            ?? trim("{$vehicle->make} {$vehicle->model}")
            ?: "Vehicle #{$vehicle->id}";

        $litresFormatted = number_format($this->fuelLitres, 1);
        $percentSuffix = $this->fuelPercent !== null ? " ({$this->fuelPercent}%)" : '';

        // 1. Resolve Admin / Fleet Manager recipients via company_users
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

        // 2. Include currently assigned driver
        $driver = $vehicle->currentAssignment?->companyUser?->user;
        $recipients = $managers->when($driver, fn ($c) => $c->push($driver))->unique('id');

        // 3. Dispatch Emails
        $alertKey = "low-fuel:{$this->alarmId}"; // or $alarm->id

        foreach ($recipients as $user) {
            if (empty($user->email)) {
                continue;
            }

            $emailKey = "alert-email-sent:{$alertKey}:" . sha1(strtolower(trim($user->email)));
            if (Cache::has($emailKey)) {
                continue;
            }

            Mail::to($user->email)->send(
                new LowFuelAlertMail(/* keep your existing constructor args */)
            );
            Cache::put($emailKey, true, now()->addDay());
        }

        // 4. Dispatch single-page SMS (< 160 chars)
        $phones = $recipients->pluck('phone')->filter()->all();
        $smsBody = "Fleetwize Alert: Low fuel on {$plate} — {$litresFormatted}L{$percentSuffix} remaining. Please refuel promptly.";

        $sms->send($phones, $smsBody);
    }
}
