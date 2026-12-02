<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Low Fuel Level Alert</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5; margin: 0; padding: 24px; background-color: #f9fafb;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px;">
        <p style="margin: 0 0 8px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.05em; color: #dc2626; font-weight: bold;">
            Low Fuel Level Alert (&le; 10.0 L)
        </p>
        <h2 style="margin: 0 0 16px; font-size: 20px; color: #111827;">
            {{ $plate }} ({{ $vehicleLabel }})
        </h2>

        <p style="margin: 0 0 16px;">
            The fuel tank level for <strong>{{ $plate }}</strong> has dropped to
            <strong>{{ $fuelLitres }} L</strong>@if($fuelPercent !== null) ({{ $fuelPercent }}%)@endif.
            Please arrange refueling promptly to avoid engine fuel starvation or unscheduled downtime.
        </p>

        <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 14px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Remaining Fuel</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; color: #dc2626; text-align: right;">
                    {{ $fuelLitres }} L @if($fuelPercent !== null) ({{ $fuelPercent }}%) @endif
                </td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Assigned Driver</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; text-align: right;">{{ $driverName }}</td>
            </tr>
            @if($currentOdometer !== null)
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Current Odometer</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; text-align: right;">{{ number_format((float) $currentOdometer) }} km</td>
            </tr>
            @endif
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Recorded At</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; text-align: right;">{{ $recordedAt }}</td>
            </tr>
        </table>

        <a href="{{ $vehicleUrl }}" style="display: inline-block; background-color: #111827; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-size: 14px; font-weight: 600;">
            View Vehicle Telemetry
        </a>

        <p style="margin: 24px 0 0; font-size: 12px; color: #9ca3af;">
            Sent by {{ $companyName }} via Fleetwize.
        </p>
    </div>
</body>
</html>