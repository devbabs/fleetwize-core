<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Alarms, Breaches & Compliance Alerts - {{ $company->name }}</title>
    <style>
        @page { margin: 22mm 14mm 18mm 14mm; size: a4 portrait; }
        body { font-family: DejaVu Sans, Helvetica, Arial, sans-serif; color: #1e293b; font-size: 10px; line-height: 1.35; margin: 0; }
        .header { border-bottom: 2px solid #0f172a; padding-bottom: 10px; margin-bottom: 14px; }
        .header table { width: 100%; }
        .company-title { font-size: 17px; font-weight: 700; color: #0f172a; }
        .report-subtitle { font-size: 11px; color: #64748b; margin-top: 2px; }
        .meta-table { text-align: right; font-size: 9px; color: #475569; }
        .kpi-table { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .kpi-table td { border: 1px solid #cbd5e1; background: #f8fafc; padding: 8px 10px; width: 33.33%; }
        .kpi-label { font-size: 8.5px; text-transform: uppercase; color: #64748b; }
        .kpi-val { font-size: 15px; font-weight: 700; color: #0f172a; margin-top: 2px; }
        .data-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .data-table th { background-color: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 6px; font-size: 8.5px; text-transform: uppercase; color: #475569; text-align: left; }
        .data-table td { padding: 5px 6px; border-bottom: 1px solid #f1f5f9; font-size: 9px; vertical-align: top; word-wrap: break-word; }
        .badge { display: inline-block; padding: 2px 5px; border-radius: 3px; font-size: 8px; font-weight: 700; }
        .badge-critical { background-color: #fee2e2; color: #b91c1c; }
        .badge-warning  { background-color: #fef3c7; color: #92400e; }
        .badge-info     { background-color: #e2e8f0; color: #334155; }
        .text-center { text-align: center; }
    </style>
</head>
<body>
    <div class="header">
        <table>
            <tr>
                <td>
                    <div class="company-title">{{ $company->name }}</div>
                    <div class="report-subtitle">Alarms, Geofence Breaches &amp; Compliance Alerts</div>
                </td>
                <td class="meta-table">
                    <div><strong>Period:</strong> {{ $start->format('M d, Y') }} — {{ $end->format('M d, Y') }}</div>
                    <div><strong>Filter:</strong> {{ ucfirst($alarmCategory) }} / {{ ucfirst($alarmStatus) }}</div>
                    <div><strong>Generated:</strong> {{ $generatedAt->format('M d, Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="kpi-table">
        <tr>
            <td>
                <div class="kpi-label">Total Alerts</div>
                <div class="kpi-val">{{ number_format($totalCount) }}</div>
            </td>
            <td>
                <div class="kpi-label">Active / Unresolved</div>
                <div class="kpi-val" style="color: #b91c1c;">{{ number_format($activeCount) }}</div>
            </td>
            <td>
                <div class="kpi-label">Critical &amp; High (Shown)</div>
                <div class="kpi-val">{{ number_format($criticalHighCount) }}</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th style="width: 15%;">Timestamp</th>
                <th style="width: 15%;">Vehicle</th>
                <th style="width: 18%;">Alert Type</th>
                <th style="width: 10%;">Severity</th>
                <th style="width: 32%;">Details</th>
                <th style="width: 10%;" class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($alarms as $alarm)
                @php
                    $sevClass = match (strtolower($alarm['severity'])) {
                        'critical', 'high' => 'badge-critical',
                        'warning' => 'badge-warning',
                        default => 'badge-info',
                    };
                @endphp
                <tr>
                    <td>{{ $alarm['timestamp'] }}</td>
                    <td>
                        <strong>{{ $alarm['plate'] }}</strong>
                        @if ($alarm['vehicle'])
                            <div style="color: #64748b; font-size: 8px;">{{ $alarm['vehicle'] }}</div>
                        @endif
                    </td>
                    <td>{{ $alarm['typeLabel'] }}</td>
                    <td><span class="badge {{ $sevClass }}">{{ $alarm['severity'] }}</span></td>
                    <td>{{ $alarm['description'] }}</td>
                    <td class="text-center">{{ $alarm['status'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center" style="padding: 24px; color: #64748b;">
                        No alerts matched the selected filters for {{ $start->format('M d, Y') }} — {{ $end->format('M d, Y') }}.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>