<?php

namespace App\Jobs;

use App\Mail\MaintenanceAlertMail;
use App\Models\MaintenanceAlert;
use App\Services\KudiSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SendMaintenanceAlertNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public int $maintenanceAlertId,
        public bool $isOverdue,
    ) {}

    public function handle(KudiSmsService $sms): void
    {
        $alert = MaintenanceAlert::with(['vehicle.company.users', 'vehicle.trackerState', 'schedule'])
            ->find($this->maintenanceAlertId);

        if (! $alert || ! $alert->vehicle) {
            return;
        }

        $vehicle = $alert->vehicle;
        $plate = $vehicle->license_plate ?? trim("{$vehicle->make} {$vehicle->model}") ?: "Vehicle #{$vehicle->id}";
        $scheduleName = $alert->schedule?->name ?? 'Scheduled service';
        $statusLabel = $this->isOverdue ? 'OVERDUE' : 'DUE SOON';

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

        $alertKey = "maintenance:{$this->maintenanceAlertId}"; // or $alert->id

        foreach ($managers as $user) {
            if (empty($user->email)) {
                continue;
            }

            $emailKey = "alert-email-sent:{$alertKey}:" . sha1(strtolower(trim($user->email)));
            if (Cache::has($emailKey)) {
                continue;
            }

            Mail::to($user->email)->send(
                new MaintenanceAlertMail($alert, $this->isOverdue) // keep your existing constructor args
            );
            Cache::put($emailKey, true, now()->addDay());
        }

        $phones = $managers->pluck('phone')->filter()->all();
        $smsBody = "Fleetwize Alert: {$scheduleName} for {$plate} is {$statusLabel}. {$alert->description}";
        $smsBody = mb_strimwidth($smsBody, 0, 158, '...');

        $sms->send($phones, $smsBody);
    }
}
