<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Operating Expenses & Fleet TCO</title>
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
    <h1>{{ $company->name }} — Operating Expenses &amp; Fleet TCO</h1>
    <div class="meta">
        Period: {{ $start->format('M d, Y') }} to {{ $end->format('M d, Y') }} |
        Operating: NGN {{ number_format($totalOperating, 0) }} |
        Fuel: NGN {{ number_format($totalFuel, 0) }} |
        Combined TCO: NGN {{ number_format($combinedTco, 0) }}
    </div>

    <h2>1. Per-Vehicle Total Cost of Ownership (TCO)</h2>
    <table>
        <thead>
            <tr>
                <th>Plate</th>
                <th>Vehicle</th>
                <th class="num">Operating (NGN)</th>
                <th class="num">Fuel (NGN)</th>
                <th class="num">Combined TCO (NGN)</th>
                <th class="num">Distance (km)</th>
                <th class="num">Cost / km</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($tcoRows as $row)
                <tr>
                    <td><strong>{{ $row['plate'] }}</strong></td>
                    <td>{{ $row['vehicle'] }}</td>
                    <td class="num">{{ number_format($row['operating_spend'], 0) }}</td>
                    <td class="num">{{ number_format($row['fuel_spend'], 0) }}</td>
                    <td class="num"><strong>{{ number_format($row['total_tco'], 0) }}</strong></td>
                    <td class="num">{{ number_format($row['distance_km'], 1) }}</td>
                    <td class="num">{{ $row['cost_per_km'] !== null ? 'NGN ' . number_format($row['cost_per_km'], 2) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty">No operating or fuel costs recorded for this period.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>2. Non-Fuel Expense Transactions</h2>
    <table>
        <thead>
            <tr>
                <th>Date</th>
                <th>Plate</th>
                <th>Category</th>
                <th class="num">Amount (NGN)</th>
                <th>Recurring</th>
                <th>Notes</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($expenses as $expense)
                <tr>
                    <td>{{ $expense->date?->format('Y-m-d') ?? '—' }}</td>
                    <td>{{ $expense->vehicle?->license_plate ?? '—' }}</td>
                    <td style="text-transform: capitalize;">{{ str_replace('_', ' ', $expense->expense_type) }}</td>
                    <td class="num">{{ number_format((float) $expense->amount, 0) }}</td>
                    <td>{{ $expense->is_recurring ? ucfirst((string) ($expense->recurring_frequency ?? 'Yes')) : '—' }}</td>
                    <td>{{ $expense->notes ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty">No operating expenses logged for this period.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>