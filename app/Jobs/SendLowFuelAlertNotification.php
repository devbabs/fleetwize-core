<?php

namespace App\Jobs;

use App\Mail\LowFuelAlertMail;
use App\Models\VehicleAlarm;
use App\Services\KudiSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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
            ->whereIn('role', ['admin', 'company_admin', 'fleet-manager', 'fleet_manager'])
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter() ?? collect();

        // 2. Include currently assigned driver
        $driver = $vehicle->currentAssignment?->companyUser?->user;
        $recipients = $managers->when($driver, fn ($c) => $c->push($driver))->unique('id');

        // 3. Dispatch Emails
        foreach ($recipients as $user) {
            if (! empty($user->email)) {
                Mail::to($user->email)->send(
                    new LowFuelAlertMail($alarm, $this->fuelLitres, $this->fuelPercent)
                );
            }
        }

        // 4. Dispatch single-page SMS (< 160 chars)
        $phones = $recipients->pluck('phone')->filter()->all();
        $smsBody = "Fleetwize Alert: Low fuel on {$plate} — {$litresFormatted}L{$percentSuffix} remaining. Please refuel promptly.";

        $sms->send($phones, $smsBody);
    }
}
