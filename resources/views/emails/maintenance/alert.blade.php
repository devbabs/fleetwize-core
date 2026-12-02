<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
</head>
<body style="font-family: Arial, sans-serif; color: #1f2937; line-height: 1.5; margin: 0; padding: 24px; background-color: #f9fafb;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e5e7eb; border-radius: 8px; padding: 24px;">
        <p style="margin: 0 0 8px; font-size: 12px; text-transform: uppercase; letter-spacing: 0.05em; color: {{ $isOverdue ? '#dc2626' : '#d97706' }}; font-weight: bold;">
            {{ $isOverdue ? 'Maintenance Overdue' : 'Maintenance Due Soon' }}
        </p>
        <h2 style="margin: 0 0 16px; font-size: 20px; color: #111827;">{{ $title }}</h2>

        <p style="margin: 0 0 16px;">{{ $description }}</p>

        <table style="width: 100%; border-collapse: collapse; margin-bottom: 20px; font-size: 14px;">
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Vehicle</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; text-align: right;">{{ $plate }} ({{ $vehicleLabel }})</td>
            </tr>
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Service Task</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; text-align: right;">{{ $scheduleName }}</td>
            </tr>
            @if($currentOdometer !== null)
            <tr>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; color: #6b7280;">Current Odometer</td>
                <td style="padding: 8px 0; border-bottom: 1px solid #f3f4f6; font-weight: 600; text-align: right;">{{ number_format((float) $currentOdometer) }} km</td>
            </tr>
            @endif
        </table>

        <a href="{{ $vehicleUrl }}" style="display: inline-block; background-color: #111827; color: #ffffff; text-decoration: none; padding: 10px 18px; border-radius: 6px; font-size: 14px; font-weight: 600;">
            View Vehicle Maintenance
        </a>

        <p style="margin: 24px 0 0; font-size: 12px; color: #9ca3af;">
            Sent by {{ $companyName }} via Fleetwize.
        </p>
    </div>
</body>
</html>