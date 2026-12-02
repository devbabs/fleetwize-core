<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Fleet Status & Diagnostics — {{ $company->name }}</title>
    <style>
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; color: #0f172a; font-size: 10px; }
        h1 { font-size: 18px; margin-bottom: 2px; }
        .muted { color: #64748b; font-size: 10px; margin-top: 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { text-align: left; padding: 6px 8px; border-bottom: 1px solid #e2e8f0; font-size: 9.5px; }
        th { background: #0f172a; color: #ffffff; text-transform: uppercase; font-size: 8.5px; }
        tr:nth-child(even) { background: #f8fafc; }
        .num { text-align: right; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 999px; font-size: 8.5px; font-weight: 600; }
        .badge-online { background: #dcfce7; color: #166534; }
        .badge-offline { background: #f1f5f9; color: #64748b; }
    </style>
</head>
<body>
    <h1>{{ $company->name }} — Fleet Status &amp; CAN Diagnostics</h1>
    <p class="muted">Generated {{ $generatedAt->format('d M Y, H:i') }}</p>

    <table>
        <thead>
            <tr>
                <th>Plate</th>
                <th>Vehicle</th>
                <th>Driver</th>
                <th>Status</th>
                <th class="num">Odometer</th>
                <th class="num">Fuel Tank</th>
                <th class="num">Battery</th>
                <th>Tracker</th>
                <th class="num">Open Alarms</th>
                <th class="num">DTC Faults</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($vehicles as $vehicle)
                @php
                    $state = $vehicle->trackerState;
                    $odo = (float) ($state?->odometer ?? $vehicle->mileage ?? 0);
                @endphp
                <tr>
                    <td><strong>{{ $vehicle->license_plate ?? '—' }}</strong></td>
                    <td>{{ trim(($vehicle->make ?? '') . ' ' . ($vehicle->model ?? '')) ?: '—' }}</td>
                    <td>{{ $vehicle->current_driver_name ?? 'Unassigned' }}</td>
                    <td style="text-transform: capitalize;">{{ $vehicle->status }}</td>
                    <td class="num">{{ number_format($odo, 1) }} km</td>
                    <td class="num">
                        @if ($state?->fuel_level !== null)
                            {{ number_format((float) $state->fuel_level, 1) }} L
                            @if ($state?->fuel_level_percent !== null) ({{ $state->fuel_level_percent }}%) @endif
                        @elseif ($state?->fuel_level_percent !== null)
                            {{ $state->fuel_level_percent }}%
                        @else
                            —
                        @endif
                    </td>
                    <td class="num">{{ $state?->battery_voltage !== null ? number_format((float) $state->battery_voltage, 1) . ' V' : '—' }}</td>
                    <td>
                        @if ($state?->isOnline())
                            <span class="badge badge-online">Online</span>
                        @else
                            <span class="badge badge-offline">Offline</span>
                        @endif
                    </td>
                    <td class="num">{{ $vehicle->open_alarms_count ?? 0 }}</td>
                    <td class="num">{{ $vehicle->faults_count ?? 0 }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>