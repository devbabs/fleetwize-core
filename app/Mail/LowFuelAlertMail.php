<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LowFuelAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public VehicleAlarm $alarm,
        public float $fuelLitres,
        public ?int $fuelPercent = null,
    ) {}

    public function envelope(): Envelope
    {
        $vehicle = $this->alarm->vehicle;
        $plate = $vehicle?->license_plate
            ?? trim("{$vehicle?->make} {$vehicle?->model}")
            ?: "Vehicle #{$this->alarm->vehicle_id}";

        $litresFormatted = number_format($this->fuelLitres, 1);

        return new Envelope(
            subject: "[LOW FUEL] {$plate} has {$litresFormatted} L remaining",
        );
    }

    public function content(): Content
    {
        $vehicle = $this->alarm->vehicle;
        $driver = $vehicle?->currentAssignment?->companyUser?->user;
        $driverName = $driver
            ? trim("{$driver->first_name} {$driver->last_name}")
            : 'Unassigned';

        $baseUrl = rtrim(config('app.url'), '/');

        return new Content(
            view: 'emails.fuel.low-fuel',
            with: [
                'companyName' => $vehicle?->company?->name ?? config('app.name', 'Fleetwize'),
                'plate' => $vehicle?->license_plate ?? '—',
                'vehicleLabel' => trim("{$vehicle?->make} {$vehicle?->model}") ?: '—',
                'driverName' => $driverName ?: 'Unassigned',
                'fuelLitres' => number_format($this->fuelLitres, 1),
                'fuelPercent' => $this->fuelPercent,
                'currentOdometer' => $vehicle?->trackerState?->odometer ?? $vehicle?->mileage,
                'recordedAt' => $this->alarm->gps_time?->format('M d, Y H:i') ?? now()->format('M d, Y H:i'),
                'vehicleUrl' => "{$baseUrl}/vehicles/{$vehicle?->id}",
            ],
        );
    }
}