<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Fuel Reconciliation & Efficiency Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 17px; margin-bottom: 4px; color: #0f172a; }
        h2 { font-size: 12px; margin: 16px 0 6px; color: #0f172a; text-transform: uppercase; }
        .meta { font-size: 9.5px; color: #64748b; margin-bottom: 12px; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #cbd5e1; padding: 5px 7px; text-align: left; }
        th { background-color: #f1f5f9; font-weight: bold; font-size: 9px; text-transform: uppercase; }
        .num { text-align: right; }
        .empty { text-align: center; padding: 16px; color: #64748b; }
    </style>
</head>
<body>
    <h1>{{ $company->name }} — Fuel Reconciliation &amp; Efficiency</h1>
    <div class="meta">
        Period: {{ $start->format('M d, Y') }} to {{ $end->format('M d, Y') }} |
        Purchased: {{ number_format($totalPurchased, 1) }} L |
        CAN Burned: {{ number_format($totalBurned, 1) }} L |
        Total Spend: NGN {{ number_format($totalSpend, 0) }}
    </div>

    <h2>1. Per-Vehicle Efficiency &amp; Receipt Reconciliation</h2>
    <table>
        <thead>
            <tr>
                <th>Plate</th>
                <th>Vehicle</th>
                <th class="num">Distance (km)</th>
                <th class="num">Purchased (L)</th>
                <th class="num">CAN Burned (L)</th>
                <th class="num">Variance (L)</th>
                <th class="num">Economy</th>
                <th class="num">Idle Loss (NGN)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($reconciliation as $row)
                <tr>
                    <td><strong>{{ $row['plate'] }}</strong></td>
                    <td>{{ $row['vehicle'] }}</td>
                    <td class="num">{{ number_format($row['distance_km'], 1) }}</td>
                    <td class="num">{{ number_format($row['purchased_litres'], 1) }}</td>
                    <td class="num">{{ $row['burned_litres'] > 0 ? number_format($row['burned_litres'], 1) : '—' }}</td>
                    <td class="num">{{ $row['variance_litres'] !== null ? ($row['variance_litres'] > 0 ? '+' : '') . number_format($row['variance_litres'], 1) : '—' }}</td>
                    <td class="num">{{ $row['km_per_litre'] !== null ? $row['km_per_litre'] . ' km/L' : '—' }}</td>
                    <td class="num">{{ number_format($row['idle_waste_cost'], 0) }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="empty">No fuel or telemetry data recorded in this window.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. Refueling Receipts Log</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Plate</th>
                <th class="num">Litres</th>
                <th class="num">Price / L (NGN)</th>
                <th class="num">Total (NGN)</th>
                <th class="num">Odometer (km)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($entries as $entry)
                <tr>
                    <td>{{ $entry->date?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $entry->vehicle?->license_plate ?? '—' }}</td>
                    <td class="num">{{ number_format((float) $entry->litres, 1) }}</td>
                    <td class="num">{{ number_format((float) $entry->price_per_litre, 2) }}</td>
                    <td class="num">{{ number_format((float) $entry->litres * (float) $entry->price_per_litre, 0) }}</td>
                    <td class="num">{{ $entry->meter_reading ? number_format((float) $entry->meter_reading, 0) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No fuel receipts logged for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>