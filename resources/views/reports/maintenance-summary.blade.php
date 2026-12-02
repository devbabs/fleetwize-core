<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Maintenance & Document Compliance</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 17px; margin-bottom: 4px; color: #0f172a; }
        h2 { font-size: 12px; margin: 18px 0 6px; color: #0f172a; text-transform: uppercase; }
        .meta { font-size: 9.5px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background-color: #f1f5f9; font-weight: bold; font-size: 9px; text-transform: uppercase; }
        .num { text-align: right; }
        .empty { text-align: center; padding: 16px; color: #64748b; }
    </style>
</head>
<body>
    <h1>{{ $company->name }} — Maintenance &amp; Compliance Audit</h1>
    <div class="meta">Generated: {{ $generatedAt->format('M d, Y H:i') }}</div>

    <h2>1. Active Maintenance Schedules</h2>
    <table>
        <thead>
            <tr>
                <th>Plate</th>
                <th>Vehicle</th>
                <th>Service Task</th>
                <th class="num">Odometer (km)</th>
                <th class="num">Remaining</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($schedules as $row)
                <tr>
                    <td><strong>{{ $row['plate'] }}</strong></td>
                    <td>{{ $row['vehicle'] ?: '—' }}</td>
                    <td>{{ $row['task'] }}</td>
                    <td class="num">{{ number_format($row['current_odo'], 0) }}</td>
                    <td class="num">
                        {{ collect([
                            $row['remaining_km'] !== null ? number_format($row['remaining_km']) . ' km' : null,
                            $row['days_remaining'] !== null ? $row['days_remaining'] . ' d' : null,
                        ])->filter()->implode(' / ') ?: '—' }}
                    </td>
                    <td><strong>{{ $row['status'] }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No active maintenance schedules configured.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. Vehicle Compliance Documents</h2>
    <table>
        <thead>
            <tr>
                <th>Plate</th>
                <th>Document</th>
                <th>Expiry Date</th>
                <th class="num">Days Remaining</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($documents as $doc)
                <tr>
                    <td><strong>{{ $doc['plate'] }}</strong></td>
                    <td>{{ $doc['title'] }}</td>
                    <td>{{ $doc['expires_at'] }}</td>
                    <td class="num">{{ $doc['days_left'] !== null ? $doc['days_left'] . ' d' : '—' }}</td>
                    <td><strong>{{ $doc['status'] }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="5" class="empty">No vehicle compliance documents recorded.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>