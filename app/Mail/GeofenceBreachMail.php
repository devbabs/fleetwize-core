<?php

namespace App\Mail;

use App\Models\VehicleAlarm;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class GeofenceBreachMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public VehicleAlarm $alarm,
    ) {}

    public function envelope(): Envelope
    {
        $vehicle = $this->alarm->vehicle;
        $geofenceName = $this->alarm->geofence?->name ?? 'Geofence Zone';
        $plate = $vehicle?->license_plate
            ?? trim("{$vehicle?->make} {$vehicle?->model}")
            ?: "Vehicle #{$this->alarm->vehicle_id}";

        return new Envelope(
            subject: "[BREACH] {$plate} — {$geofenceName}",
        );
    }

    public function content(): Content
    {
        $vehicle = $this->alarm->vehicle;
        $company = $vehicle?->company;
        $geofence = $this->alarm->geofence;

        $lat = $this->alarm->latitude !== null ? (float) $this->alarm->latitude : null;
        $lng = $this->alarm->longitude !== null ? (float) $this->alarm->longitude : null;
        $eventTime = $this->alarm->gps_time ?? $this->alarm->created_at;

        return new Content(
            view: 'emails.geofencing.breach',
            with: [
                'companyName' => $company?->name ?? config('app.name', 'Fleetwize'),
                'geofenceName' => $geofence?->name ?? 'Geofence Zone',
                'breachSummary' => $this->alarm->alarm_description ?? 'Geofence breach detected.',
                'ruleDetails' => $this->alarm->description ?: '—',
                'plate' => $vehicle?->license_plate ?? '—',
                'vehicleLabel' => trim("{$vehicle?->make} {$vehicle?->model}") ?: '—',
                'eventTime' => $eventTime
                    ? $eventTime->copy()->timezone('Africa/Lagos')->format('M d, Y g:i A') . ' WAT'
                    : '—',
                'coordinates' => ($lat !== null && $lng !== null)
                    ? sprintf('%.5f, %.5f', $lat, $lng)
                    : '—',
                'mapUrl' => ($lat !== null && $lng !== null)
                    ? sprintf('https://www.google.com/maps?q=%s,%s', $lat, $lng)
                    : null,
                'vehicleUrl' => $this->tenantUrl($company?->slug, "/vehicles/{$this->alarm->vehicle_id}"),
                'alarmsUrl' => $this->tenantUrl($company?->slug, "/alarms?vehicle_id={$this->alarm->vehicle_id}"),
            ],
        );
    }

    protected function tenantUrl(?string $slug, string $path): string
    {
        $baseUrl = rtrim((string) config('app.url'), '/');
        $path = '/' . ltrim($path, '/');

        if (! $slug) {
            return "{$baseUrl}{$path}";
        }

        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';
        $port = isset($parts['port']) ? ":{$parts['port']}" : '';

        if ($host === '') {
            return "{$baseUrl}{$path}";
        }

        $rootHost = preg_replace('/^(app|www)\./i', '', $host) ?: $host;

        if (str_starts_with(strtolower($rootHost), strtolower($slug) . '.')) {
            return "{$scheme}://{$rootHost}{$port}{$path}";
        }

        return "{$scheme}://{$slug}.{$rootHost}{$port}{$path}";
    }
}