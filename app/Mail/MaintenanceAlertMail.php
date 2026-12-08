<?php

namespace App\Mail;

use App\Models\MaintenanceAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MaintenanceAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public MaintenanceAlert $maintenanceAlert,
        public bool $isOverdue,
    ) {}

    public function envelope(): Envelope
    {
        $vehicle = $this->maintenanceAlert->vehicle;
        $scheduleName = $this->maintenanceAlert->schedule?->name ?? 'Scheduled Maintenance';
        $plate = $vehicle?->license_plate
            ?? trim("{$vehicle?->make} {$vehicle?->model}")
            ?: "Vehicle #{$this->maintenanceAlert->vehicle_id}";

        $prefix = $this->isOverdue ? '[OVERDUE]' : '[DUE SOON]';

        return new Envelope(
            subject: "{$prefix} {$scheduleName} for {$plate}",
        );
    }

    public function content(): Content
    {
        $this->maintenanceAlert->loadMissing(['vehicle.company', 'vehicle.trackerState', 'schedule']);

        $vehicle = $this->maintenanceAlert->vehicle;
        $company = $vehicle?->company;

        $appUrl = rtrim((string) config('app.url', 'https://fleetwize.io'), '/');
        $scheme = parse_url($appUrl, PHP_URL_SCHEME) ?: 'https';
        $host = parse_url($appUrl, PHP_URL_HOST) ?: config('app.tenant_domain', 'fleetwize.io');

        $baseUrl = filled($company?->slug)
            ? "{$scheme}://{$company->slug}.{$host}"
            : $appUrl;

        return new Content(
            view: 'emails.maintenance.alert',
            with: [
                'companyName' => $company?->name ?? config('app.name', 'Fleetwize'),
                'scheduleName' => $this->maintenanceAlert->schedule?->name ?? 'Scheduled Maintenance',
                'title' => $this->maintenanceAlert->title,
                'description' => $this->maintenanceAlert->description,
                'plate' => $vehicle?->license_plate ?? '—',
                'vehicleLabel' => trim("{$vehicle?->make} {$vehicle?->model}") ?: '—',
                'currentOdometer' => $vehicle?->trackerState?->odometer ?? $vehicle?->mileage,
                'isOverdue' => $this->isOverdue,
                'vehicleUrl' => "{$baseUrl}/vehicles/{$vehicle?->id}",
            ],
        );
    }
}