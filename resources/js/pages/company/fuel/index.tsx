import { Head, router, useForm } from '@inertiajs/react';
import {
    AlertTriangle,
    Droplets,
    Flame,
    Fuel,
    Gauge,
    Plus,
    Trash2,
    TrendingDown,
    Zap,
} from 'lucide-react';
import { useState } from 'react';
import {
    CartesianGrid,
    Line,
    LineChart,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import CompanyLayout from '@/layouts/company/company-layout';
import { cn } from '@/lib/utils';
import type { Paginated } from '@/types/pagination';

type FuelEntry = {
    id: number;
    vehicleId: number;
    vehicle: string;
    vehicleLabel: string | null;
    vendor: string | null;
    reference: string | null;
    date: string | null;
    litres: number;
    pricePerLitre: number;
    total: number;
    meterReading: number | null;
};

type VehicleOption = {
    id: number;
    plate: string;
    label: string;
    engineType: string;
    currentOdometer: number | null;
};

type VendorOption = {
    id: number;
    name: string;
};

type Summary = {
    totalCost: number;
    purchasedLitres: number;
    burnedLitres: number;
    varianceLitres: number | null;
    avgPricePerLitre: number;
    entriesCount: number;
    totalDistanceKm: number;
    fleetKmPerLitre: number | null;
    costPerKm: number | null;
    totalIdleMinutes: number;
    idleWasteLitres: number;
    idleWasteCost: number;
    evVehiclesCount: number;
    ignitionSnapshotsCount: number;
};

type ChartSeriesItem = {
    vehicleId: number;
    plate: string;
    label: string;
    engineType: string;
    color: string;
    dataKey: string;
    pointsCount: number;
    latestLitres: number | null;
    latestPercent: number | null;
};

type SnapshotPointMeta = {
    plate: string;
    engineType: string;
    litres: number | null;
    percent: number | null;
    odometerKm: number | null;
    delta: number | null;
    unit: 'L' | '%';
};

type IgnitionChartPoint = {
    ts: number;
    label: string;
    fullDate: string;
    [key: string]: string | number | SnapshotPointMeta | undefined;
};

type IgnitionFuelChart = {
    metric: 'litres' | 'percent';
    hasLitresData: boolean;
    hasPercentData: boolean;
    series: ChartSeriesItem[];
    points: IgnitionChartPoint[];
};

type VehicleBreakdownRow = {
    id: number;
    plate: string;
    label: string;
    engineType: string;
    ignitionEventsCount: number;
    purchasedLitres: number;
    burnedLitres: number;
    varianceLitres: number | null;
    spend: number;
    distanceKm: number;
    kmPerLitre: number | null;
    costPerKm: number | null;
    idleMinutes: number;
    idleWasteCost: number;
    liveFuelLitres: number | null;
    liveFuelPercent: number | null;
};

type DriverInsightRow = {
    driverId: number;
    driverName: string;
    distanceKm: number;
    kmPerLitre: number | null;
    idleMinutes: number;
    idleWasteLitres: number;
    idleWasteCost: number;
    harshAccelEvents: number;
    overspeedEvents: number;
};

function formatDate(value: string | null) {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString(undefined, { dateStyle: 'medium' });
}

function formatCurrency(value: number) {
    return `₦${value.toLocaleString(undefined, { maximumFractionDigits: 0 })}`;
}

function formatDurationMinutes(minutes: number) {
    if (minutes <= 0) {
        return '0m';
    }
    const hrs = Math.floor(minutes / 60);
    const mins = minutes % 60;
    return hrs > 0 ? `${hrs}h ${mins}m` : `${mins}m`;
}

function formatChartTick(ts: number) {
    return new Date(ts).toLocaleDateString('en-NG', {
        month: 'short',
        day: 'numeric',
    });
}

function EngineTypeBadge({ engineType }: { engineType: string }) {
    switch (engineType) {
        case 'ev':
            return (
                <Badge variant="outline" className="gap-1 border-emerald-500/30 text-[10px] text-emerald-700 dark:text-emerald-400">
                    <Zap className="size-2.5" />
                    EV
                </Badge>
            );
        case 'diesel':
            return (
                <Badge variant="outline" className="border-slate-500/30 text-[10px] text-slate-700 dark:text-slate-300">
                    Diesel
                </Badge>
            );
        case 'hybrid':
            return (
                <Badge variant="outline" className="border-sky-500/30 text-[10px] text-sky-700 dark:text-sky-400">
                    Hybrid
                </Badge>
            );
        case 'petrol':
        default:
            return (
                <Badge variant="outline" className="text-[10px] text-muted-foreground">
                    Petrol
                </Badge>
            );
    }
}

function IgnitionFuelTooltip({
    active,
    payload,
}: {
    active?: boolean;
    payload?: Array<{
        dataKey?: string | number;
        color?: string;
        payload?: IgnitionChartPoint;
    }>;
}) {
    if (!active || !payload || payload.length === 0) {
        return null;
    }

    const row = payload[0]?.payload;
    if (!row) {
        return null;
    }

    const items = payload
        .map((entry) => {
            const key = String(entry.dataKey ?? '');
            if (!key.startsWith('v_')) {
                return null;
            }
            const metaKey = `meta_${key.slice(2)}`;
            const meta = row[metaKey] as SnapshotPointMeta | undefined;
            if (!meta) {
                return null;
            }
            return { key, color: entry.color ?? '#89c44b', meta };
        })
        .filter((item): item is { key: string; color: string; meta: SnapshotPointMeta } => item !== null);

    if (items.length === 0) {
        return null;
    }

    return (
        <div className="min-w-[210px] rounded-lg border border-border bg-card p-3 text-xs text-card-foreground shadow-md">
            <p className="mb-2 border-b border-border pb-1.5 font-semibold text-foreground">
                {row.fullDate}
            </p>
            <div className="space-y-2">
                {items.map(({ key, color, meta }) => (
                    <div key={key} className="space-y-0.5">
                        <div className="flex items-center justify-between gap-3">
                            <span className="flex items-center gap-1.5 font-medium">
                                <span
                                    className="size-2 shrink-0 rounded-full"
                                    style={{ backgroundColor: color }}
                                />
                                {meta.plate}
                            </span>
                            <span className="font-semibold">
                                {meta.unit === '%'
                                    ? `${meta.percent ?? '—'}%`
                                    : `${meta.litres !== null ? meta.litres.toFixed(1) : '—'} L`}
                            </span>
                        </div>
                        <div className="flex flex-wrap items-center gap-x-2 pl-3.5 text-[11px] text-muted-foreground">
                            <span className="capitalize">{meta.engineType}</span>
                            {meta.unit === 'L' && meta.percent !== null ? (
                                <span>· {meta.percent}% tank</span>
                            ) : null}
                            {meta.unit === '%' && meta.litres !== null ? (
                                <span>· {meta.litres.toFixed(1)} L</span>
                            ) : null}
                            {meta.odometerKm !== null ? (
                                <span>· {meta.odometerKm.toLocaleString()} km</span>
                            ) : null}
                        </div>
                        {meta.delta !== null ? (
                            <p
                                className={cn(
                                    'pl-3.5 text-[11px] font-medium',
                                    meta.delta >= 5
                                        ? 'text-emerald-600 dark:text-emerald-400'
                                        : meta.delta <= -5
                                          ? 'text-destructive'
                                          : 'text-muted-foreground',
                                )}
                            >
                                vs prev ignition-on: {meta.delta > 0 ? '+' : ''}
                                {meta.delta} {meta.unit}
                            </p>
                        ) : null}
                    </div>
                ))}
            </div>
        </div>
    );
}

export default function FuelIndex({
    entries,
    filters,
    vehicles,
    vendors,
    summary,
    ignitionFuelChart,
    vehicleBreakdown,
    driverInsights,
}: {
    entries: Paginated<FuelEntry>;
    filters: { range: string; vehicleId: number | null; metric: 'litres' | 'percent' };
    vehicles: VehicleOption[];
    vendors: VendorOption[];
    summary: Summary;
    ignitionFuelChart: IgnitionFuelChart;
    vehicleBreakdown: VehicleBreakdownRow[];
    driverInsights: DriverInsightRow[];
}) {
    const [openLogDialog, setOpenLogDialog] = useState(false);
    const [hiddenVehicleIds, setHiddenVehicleIds] = useState<number[]>([]);

    const nonEvVehicles = vehicles.filter((v) => v.engineType !== 'ev');
    const selectedVehicle = filters.vehicleId
        ? vehicles.find((v) => v.id === filters.vehicleId) ?? null
        : null;
    const isEvSelected = selectedVehicle?.engineType === 'ev';

    const defaultModalVehicle = nonEvVehicles[0] ?? vehicles[0];

    const form = useForm({
        vehicle_id: defaultModalVehicle ? String(defaultModalVehicle.id) : '',
        vendor_id: '',
        date: new Date().toISOString().slice(0, 10),
        litres: '',
        price_per_litre: summary.avgPricePerLitre ? String(Math.round(summary.avgPricePerLitre)) : '1100',
        meter_reading: defaultModalVehicle?.currentOdometer
            ? String(Math.round(defaultModalVehicle.currentOdometer))
            : '',
        reference: '',
    });

    const applyFilters = (
        nextRange: string,
        nextVehicleId: string,
        nextMetric: 'litres' | 'percent' = filters.metric,
    ) => {
        router.get(
            '/fuel',
            {
                range: nextRange,
                vehicle_id: nextVehicleId === 'all' ? undefined : nextVehicleId,
                metric: nextMetric,
            },
            { preserveState: true, preserveScroll: true },
        );
    };

    const toggleSeries = (vehicleId: number) => {
        setHiddenVehicleIds((prev) =>
            prev.includes(vehicleId)
                ? prev.filter((id) => id !== vehicleId)
                : [...prev, vehicleId],
        );
    };

    const handleVehicleSelectInModal = (val: string) => {
        form.setData('vehicle_id', val);
        const found = vehicles.find((v) => String(v.id) === val);
        if (found?.currentOdometer !== null && found?.currentOdometer !== undefined) {
            form.setData('meter_reading', String(Math.round(found.currentOdometer)));
        }
    };

    const submitFuelEntry = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/fuel', {
            preserveScroll: true,
            onSuccess: () => {
                setOpenLogDialog(false);
                form.reset('litres', 'reference');
            },
        });
    };

    const deleteEntry = (id: number) => {
        if (!confirm('Remove this fuel receipt entry?')) {
            return;
        }
        router.delete(`/fuel/${id}`, { preserveScroll: true });
    };

    const visibleSeries = ignitionFuelChart.series.filter(
        (s) => !hiddenVehicleIds.includes(s.vehicleId),
    );

    const modalVehicle = vehicles.find((v) => String(v.id) === form.data.vehicle_id);

    return (
        <CompanyLayout title="Fuel Monitoring">
            <Head title="Fuel Monitoring" />

            {/* Top Filter & Action Bar */}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={filters.range}
                        onValueChange={(val) =>
                            applyFilters(
                                val,
                                filters.vehicleId ? String(filters.vehicleId) : 'all',
                            )
                        }
                    >
                        <SelectTrigger className="w-[160px]">
                            <SelectValue placeholder="Date range" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="7d">Last 7 Days</SelectItem>
                            <SelectItem value="30d">Last 30 Days</SelectItem>
                            <SelectItem value="90d">Last 90 Days</SelectItem>
                            <SelectItem value="all">All Time</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.vehicleId ? String(filters.vehicleId) : 'all'}
                        onValueChange={(val) => applyFilters(filters.range, val)}
                    >
                        <SelectTrigger className="w-[230px]">
                            <SelectValue placeholder="All Vehicles" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Fleet Vehicles</SelectItem>
                            {vehicles.map((v) => (
                                <SelectItem key={v.id} value={String(v.id)}>
                                    {v.plate} {v.label ? `(${v.label})` : ''}
                                    {v.engineType === 'ev' ? ' · EV' : ''}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <Dialog open={openLogDialog} onOpenChange={setOpenLogDialog}>
                    <DialogTrigger asChild>
                        <Button className="gap-2">
                            <Plus className="size-4" />
                            Log Fuel Receipt
                        </Button>
                    </DialogTrigger>
                    <DialogContent>
                        <form onSubmit={submitFuelEntry} className="space-y-4">
                            <DialogHeader>
                                <DialogTitle>Log Fuel Receipt</DialogTitle>
                                <DialogDescription>
                                    Record a refueling transaction to reconcile against vehicle CAN/GPS telemetry.
                                </DialogDescription>
                            </DialogHeader>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5 sm:col-span-2">
                                    <Label>Vehicle</Label>
                                    <Select
                                        value={form.data.vehicle_id}
                                        onValueChange={handleVehicleSelectInModal}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Select vehicle" />
                                        </SelectTrigger>
                                        <SelectContent position="popper" className="z-[9999]">
                                            {vehicles.map((v) => (
                                                <SelectItem key={v.id} value={String(v.id)}>
                                                    {v.plate} {v.label ? `— ${v.label}` : ''}
                                                    {v.engineType === 'ev' ? ' (EV)' : ''}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {modalVehicle?.engineType === 'ev' ? (
                                        <p className="text-xs text-amber-600 dark:text-amber-400">
                                            Selected vehicle is marked as EV — fuel receipts are typically only logged for petrol, diesel, or hybrid vehicles.
                                        </p>
                                    ) : null}
                                    {form.errors.vehicle_id ? (
                                        <p className="text-xs text-destructive">{form.errors.vehicle_id}</p>
                                    ) : null}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="fuel-date">Refuel Date</Label>
                                    <Input
                                        id="fuel-date"
                                        type="date"
                                        value={form.data.date}
                                        onChange={(e) => form.setData('date', e.target.value)}
                                        required
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="fuel-litres">Litres (L)</Label>
                                    <Input
                                        id="fuel-litres"
                                        type="number"
                                        step="0.1"
                                        placeholder="e.g. 45.5"
                                        value={form.data.litres}
                                        onChange={(e) => form.setData('litres', e.target.value)}
                                        required
                                    />
                                    {form.errors.litres ? (
                                        <p className="text-xs text-destructive">{form.errors.litres}</p>
                                    ) : null}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="fuel-price">Price per Litre (₦)</Label>
                                    <Input
                                        id="fuel-price"
                                        type="number"
                                        step="0.01"
                                        placeholder="1100"
                                        value={form.data.price_per_litre}
                                        onChange={(e) => form.setData('price_per_litre', e.target.value)}
                                        required
                                    />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="fuel-odo">Odometer (km)</Label>
                                    <Input
                                        id="fuel-odo"
                                        type="number"
                                        step="0.1"
                                        placeholder="Current km"
                                        value={form.data.meter_reading}
                                        onChange={(e) => form.setData('meter_reading', e.target.value)}
                                    />
                                </div>

                                {vendors.length > 0 ? (
                                    <div className="space-y-1.5">
                                        <Label>Station / Vendor</Label>
                                        <Select
                                            value={form.data.vendor_id || 'none'}
                                            onValueChange={(v) =>
                                                form.setData('vendor_id', v === 'none' ? '' : v)
                                            }
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue placeholder="Optional vendor" />
                                            </SelectTrigger>
                                            <SelectContent position="popper" className="z-[9999]">
                                                <SelectItem value="none">Unspecified</SelectItem>
                                                {vendors.map((vendor) => (
                                                    <SelectItem key={vendor.id} value={String(vendor.id)}>
                                                        {vendor.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>
                                ) : null}

                                <div className="space-y-1.5">
                                    <Label htmlFor="fuel-ref">Receipt / Card Ref</Label>
                                    <Input
                                        id="fuel-ref"
                                        placeholder="Optional voucher #"
                                        value={form.data.reference}
                                        onChange={(e) => form.setData('reference', e.target.value)}
                                    />
                                </div>
                            </div>

                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpenLogDialog(false)}
                                >
                                    Cancel
                                </Button>
                                <Button type="submit" disabled={form.processing}>
                                    Save Entry
                                </Button>
                            </DialogFooter>
                        </form>
                    </DialogContent>
                </Dialog>
            </div>

            {/* 4 Telemetry + Financial KPI Cards */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Total Fuel Spend</CardTitle>
                        <Fuel className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-brand-navy dark:text-white">
                            {formatCurrency(summary.totalCost)}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {summary.entriesCount} receipt(s) · Avg {formatCurrency(summary.avgPricePerLitre)}/L
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Purchased vs. Burned</CardTitle>
                        <Droplets className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-foreground">
                            {summary.purchasedLitres.toLocaleString()} L{' '}
                            <span className="text-sm font-normal text-muted-foreground">
                                / {summary.burnedLitres.toLocaleString()} L
                            </span>
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {summary.varianceLitres !== null ? (
                                <span
                                    className={
                                        summary.varianceLitres > 15
                                            ? 'font-medium text-destructive'
                                            : 'text-muted-foreground'
                                    }
                                >
                                    Variance: {summary.varianceLitres > 0 ? '+' : ''}
                                    {summary.varianceLitres} L
                                </span>
                            ) : (
                                `${summary.ignitionSnapshotsCount} ignition-on reading(s)`
                            )}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Fleet Fuel Economy</CardTitle>
                        <Gauge className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-foreground">
                            {summary.fleetKmPerLitre !== null ? `${summary.fleetKmPerLitre} km/L` : '—'}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {summary.totalDistanceKm.toLocaleString()} km driven
                            {summary.costPerKm !== null ? ` · ${formatCurrency(summary.costPerKm)}/km` : ''}
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Idle Fuel Wastage</CardTitle>
                        <Flame className="size-4 text-amber-500" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-amber-600 dark:text-amber-400">
                            {formatCurrency(summary.idleWasteCost)}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {summary.idleWasteLitres} L lost across {formatDurationMinutes(summary.totalIdleMinutes)} idle
                        </p>
                    </CardContent>
                </Card>
            </div>

            {/* Phase 3 Item 7: Ignition-On Fuel Level Line Chart + Driver Insights */}
            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div>
                            <CardTitle className="text-base">
                                Ignition-On Fuel Level Trend
                            </CardTitle>
                            <CardDescription>
                                Fuel tank reading captured at each ignition-on event across fuel vehicles
                                {summary.evVehiclesCount > 0 && !filters.vehicleId
                                    ? ` (${summary.evVehiclesCount} EV excluded)`
                                    : ''}
                            </CardDescription>
                        </div>

                        {ignitionFuelChart.hasLitresData || ignitionFuelChart.hasPercentData ? (
                            <div className="inline-flex shrink-0 rounded-md border border-border bg-muted/40 p-0.5 text-xs">
                                <button
                                    type="button"
                                    disabled={!ignitionFuelChart.hasLitresData}
                                    onClick={() =>
                                        applyFilters(
                                            filters.range,
                                            filters.vehicleId ? String(filters.vehicleId) : 'all',
                                            'litres',
                                        )
                                    }
                                    className={cn(
                                        'rounded px-2.5 py-1 font-medium transition-colors disabled:opacity-40',
                                        ignitionFuelChart.metric === 'litres'
                                            ? 'bg-background text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    Litres (L)
                                </button>
                                <button
                                    type="button"
                                    disabled={!ignitionFuelChart.hasPercentData}
                                    onClick={() =>
                                        applyFilters(
                                            filters.range,
                                            filters.vehicleId ? String(filters.vehicleId) : 'all',
                                            'percent',
                                        )
                                    }
                                    className={cn(
                                        'rounded px-2.5 py-1 font-medium transition-colors disabled:opacity-40',
                                        ignitionFuelChart.metric === 'percent'
                                            ? 'bg-background text-foreground shadow-xs'
                                            : 'text-muted-foreground hover:text-foreground',
                                    )}
                                >
                                    Tank (%)
                                </button>
                            </div>
                        ) : null}
                    </CardHeader>

                    <CardContent className="space-y-3">
                        {/* Clickable multi-vehicle legend pills */}
                        {ignitionFuelChart.series.length > 0 ? (
                            <div className="flex flex-wrap gap-2">
                                {ignitionFuelChart.series.map((s) => {
                                    const hidden = hiddenVehicleIds.includes(s.vehicleId);
                                    return (
                                        <button
                                            key={s.vehicleId}
                                            type="button"
                                            onClick={() => toggleSeries(s.vehicleId)}
                                            className={cn(
                                                'inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs transition-opacity',
                                                hidden ? 'opacity-40' : 'opacity-100',
                                            )}
                                        >
                                            <span
                                                className="size-2 rounded-full"
                                                style={{ backgroundColor: s.color }}
                                            />
                                            <span className="font-medium">{s.plate}</span>
                                            <span className="text-[10px] text-muted-foreground capitalize">
                                                {s.engineType}
                                            </span>
                                            <span className="text-[10px] text-muted-foreground">
                                                ({s.pointsCount})
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        ) : null}

                        {isEvSelected ? (
                            <div className="flex h-[260px] flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-border text-center text-sm text-muted-foreground">
                                <Zap className="size-6 text-emerald-500" />
                                <p className="font-medium text-foreground">
                                    {selectedVehicle?.plate} is an electric vehicle (EV)
                                </p>
                                <p className="max-w-xs text-xs">
                                    Ignition-on fuel level charts only apply to petrol, diesel, and hybrid vehicles.
                                </p>
                            </div>
                        ) : ignitionFuelChart.points.length === 0 ? (
                            <div className="flex h-[260px] flex-col items-center justify-center gap-1.5 rounded-lg border border-dashed border-border px-4 text-center text-sm text-muted-foreground">
                                <Fuel className="size-6 opacity-50" />
                                <p className="font-medium text-foreground">
                                    No ignition-on fuel snapshots yet
                                </p>
                                <p className="max-w-sm text-xs">
                                    Snapshots record automatically whenever a CAN-enabled fuel vehicle turns ignition on. Run the backfill command to load historical trip readings.
                                </p>
                            </div>
                        ) : (
                            <div className="h-[280px]">
                                <ResponsiveContainer width="100%" height="100%">
                                    <LineChart
                                        data={ignitionFuelChart.points}
                                        margin={{ top: 8, right: 16, left: 0, bottom: 4 }}
                                    >
                                        <CartesianGrid strokeDasharray="3 3" className="stroke-border" />
                                        <XAxis
                                            dataKey="ts"
                                            type="number"
                                            scale="time"
                                            domain={['dataMin', 'dataMax']}
                                            tickFormatter={formatChartTick}
                                            tick={{ fontSize: 11 }}
                                        />
                                        <YAxis
                                            tick={{ fontSize: 11 }}
                                            unit={ignitionFuelChart.metric === 'percent' ? '%' : ' L'}
                                            domain={
                                                ignitionFuelChart.metric === 'percent'
                                                    ? [0, 100]
                                                    : ['auto', 'auto']
                                            }
                                        />
                                        <Tooltip content={<IgnitionFuelTooltip />} />
                                        {visibleSeries.map((s) => (
                                            <Line
                                                key={s.vehicleId}
                                                type="monotone"
                                                dataKey={s.dataKey}
                                                name={s.plate}
                                                stroke={s.color}
                                                strokeWidth={2}
                                                dot={{ r: 3.5, strokeWidth: 1.5 }}
                                                activeDot={{ r: 5 }}
                                                connectNulls
                                            />
                                        ))}
                                    </LineChart>
                                </ResponsiveContainer>
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <TrendingDown className="size-4 text-brand-green" />
                            Driver Cost-Saving Insights
                        </CardTitle>
                        <CardDescription>
                            Top fuel-saving opportunities from idling &amp; harsh driving behavior
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {driverInsights.length > 0 ? (
                            driverInsights.map((driver) => (
                                <div
                                    key={driver.driverId}
                                    className="rounded-lg border border-border p-3 text-xs"
                                >
                                    <div className="flex items-center justify-between font-medium text-foreground">
                                        <span>{driver.driverName}</span>
                                        <span className="text-amber-600 dark:text-amber-400">
                                            -{formatCurrency(driver.idleWasteCost)} idle
                                        </span>
                                    </div>
                                    <div className="mt-1.5 flex flex-wrap gap-2 text-muted-foreground">
                                        <span>
                                            Idle: {formatDurationMinutes(driver.idleMinutes)} ({driver.idleWasteLitres} L)
                                        </span>
                                        {driver.kmPerLitre !== null ? (
                                            <span>· {driver.kmPerLitre} km/L</span>
                                        ) : null}
                                        {driver.harshAccelEvents > 0 ? (
                                            <span>· {driver.harshAccelEvents} rapid accel</span>
                                        ) : null}
                                    </div>
                                </div>
                            ))
                        ) : (
                            <p className="py-8 text-center text-xs text-muted-foreground">
                                Assign drivers to trips to unlock driver-level fuel efficiency and idle-wastage insights.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </div>

            {/* Per-Vehicle Efficiency & Reconciliation Breakdown */}
            <Card className="overflow-hidden py-0">
                <CardHeader className="border-b py-4">
                    <CardTitle className="text-base">Vehicle Efficiency &amp; Receipt Reconciliation</CardTitle>
                    <CardDescription>
                        Compare purchased fuel against telematics distance, CAN fuel burned, live tank levels, ignition-on events, and idle cost
                    </CardDescription>
                </CardHeader>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-6 py-3 font-medium">Vehicle</th>
                                <th className="px-6 py-3 font-medium">Live Tank</th>
                                <th className="px-6 py-3 font-medium">Ign-On Pts</th>
                                <th className="px-6 py-3 font-medium">Distance</th>
                                <th className="px-6 py-3 font-medium">Purchased</th>
                                <th className="px-6 py-3 font-medium">CAN Burned</th>
                                <th className="px-6 py-3 font-medium">Variance</th>
                                <th className="px-6 py-3 font-medium">Economy</th>
                                <th className="px-6 py-3 font-medium">Idle Loss</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {vehicleBreakdown.map((row) => (
                                <tr key={row.id}>
                                    <td className="px-6 py-3">
                                        <div className="flex items-center gap-2">
                                            <p className="font-medium text-foreground">{row.plate}</p>
                                            <EngineTypeBadge engineType={row.engineType} />
                                        </div>
                                        <p className="text-xs text-muted-foreground">{row.label}</p>
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.engineType === 'ev'
                                            ? 'N/A (EV)'
                                            : row.liveFuelLitres !== null
                                              ? `${row.liveFuelLitres} L${row.liveFuelPercent !== null ? ` (${row.liveFuelPercent}%)` : ''}`
                                              : row.liveFuelPercent !== null
                                                ? `${row.liveFuelPercent}%`
                                                : '—'}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.engineType === 'ev' ? '—' : row.ignitionEventsCount}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.distanceKm.toLocaleString()} km
                                    </td>
                                    <td className="px-6 py-3 text-foreground">
                                        {row.engineType === 'ev' ? '—' : `${row.purchasedLitres.toFixed(1)} L`}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.engineType === 'ev' || row.burnedLitres <= 0
                                            ? '—'
                                            : `${row.burnedLitres.toFixed(1)} L`}
                                    </td>
                                    <td className="px-6 py-3">
                                        {row.varianceLitres !== null ? (
                                            row.varianceLitres > 10 ? (
                                                <Badge variant="destructive" className="gap-1">
                                                    <AlertTriangle className="size-3" />
                                                    +{row.varianceLitres} L
                                                </Badge>
                                            ) : (
                                                <span className="text-muted-foreground">
                                                    {row.varianceLitres > 0
                                                        ? `+${row.varianceLitres}`
                                                        : row.varianceLitres}{' '}
                                                    L
                                                </span>
                                            )
                                        ) : (
                                            <span className="text-muted-foreground">—</span>
                                        )}
                                    </td>
                                    <td className="px-6 py-3 font-medium text-foreground">
                                        {row.kmPerLitre !== null ? `${row.kmPerLitre} km/L` : '—'}
                                    </td>
                                    <td className="px-6 py-3 text-amber-600 dark:text-amber-400">
                                        {row.idleWasteCost > 0 ? formatCurrency(row.idleWasteCost) : '—'}
                                    </td>
                                </tr>
                            ))}

                            {vehicleBreakdown.length === 0 ? (
                                <tr>
                                    <td colSpan={9} className="px-6 py-8 text-center text-muted-foreground">
                                        No telemetry or fuel activity recorded for the selected filters.
                                    </td>
                                </tr>
                            ) : null}
                        </tbody>
                    </table>
                </div>
            </Card>

            {/* Paginated Fuel Receipts Ledger */}
            <Card className="overflow-hidden py-0">
                <CardHeader className="border-b py-4">
                    <CardTitle className="text-base">Refueling Receipts Ledger</CardTitle>
                </CardHeader>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-6 py-3 font-medium">Date</th>
                                <th className="px-6 py-3 font-medium">Vehicle</th>
                                <th className="px-6 py-3 font-medium">Litres</th>
                                <th className="px-6 py-3 font-medium">Price/L</th>
                                <th className="px-6 py-3 font-medium">Total</th>
                                <th className="px-6 py-3 font-medium">Odometer</th>
                                <th className="px-6 py-3 font-medium">Station / Ref</th>
                                <th className="px-6 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {entries.data.map((entry) => (
                                <tr key={entry.id}>
                                    <td className="px-6 py-3 text-foreground">{formatDate(entry.date)}</td>
                                    <td className="px-6 py-3 text-muted-foreground">{entry.vehicle}</td>
                                    <td className="px-6 py-3 text-muted-foreground">{entry.litres.toFixed(1)} L</td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {formatCurrency(entry.pricePerLitre)}
                                    </td>
                                    <td className="px-6 py-3 font-medium text-foreground">
                                        {formatCurrency(entry.total)}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {entry.meterReading !== null
                                            ? `${entry.meterReading.toLocaleString()} km`
                                            : '—'}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {[entry.vendor, entry.reference].filter(Boolean).join(' · ') || '—'}
                                    </td>
                                    <td className="px-6 py-3 text-right">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => deleteEntry(entry.id)}
                                            title="Delete entry"
                                        >
                                            <Trash2 className="size-4 text-muted-foreground hover:text-destructive" />
                                        </Button>
                                    </td>
                                </tr>
                            ))}

                            {entries.data.length === 0 ? (
                                <tr>
                                    <td colSpan={8} className="px-6 py-10 text-center text-muted-foreground">
                                        No fuel entries logged for this period. Click "Log Fuel Receipt" to record one.
                                    </td>
                                </tr>
                            ) : null}
                        </tbody>
                    </table>
                </div>
                <Pagination links={entries.links} from={entries.from} to={entries.to} total={entries.total} />
            </Card>
        </CompanyLayout>
    );
}