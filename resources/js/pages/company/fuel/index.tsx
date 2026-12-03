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
} from 'lucide-react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    Legend,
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
import type { Paginated } from '@/types/pagination';
import { usePermission } from '@/hooks/use-permission';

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
};

type DailyPoint = {
    date: string;
    purchasedLitres: number;
    burnedLitres: number;
    spend: number;
};

type VehicleBreakdownRow = {
    id: number;
    plate: string;
    label: string;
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

export default function FuelIndex({
    entries,
    filters,
    vehicles,
    vendors,
    summary,
    dailyChart,
    vehicleBreakdown,
    driverInsights,
}: {
    entries: Paginated<FuelEntry>;
    filters: { range: string; vehicleId: number | null };
    vehicles: VehicleOption[];
    vendors: VendorOption[];
    summary: Summary;
    dailyChart: DailyPoint[];
    vehicleBreakdown: VehicleBreakdownRow[];
    driverInsights: DriverInsightRow[];
}) {
    const [openLogDialog, setOpenLogDialog] = useState(false);

    const form = useForm({
        vehicle_id: vehicles[0] ? String(vehicles[0].id) : '',
        vendor_id: '',
        date: new Date().toISOString().slice(0, 10),
        litres: '',
        price_per_litre: summary.avgPricePerLitre ? String(Math.round(summary.avgPricePerLitre)) : '1100',
        meter_reading: vehicles[0]?.currentOdometer ? String(Math.round(vehicles[0].currentOdometer)) : '',
        reference: '',
    });

    const applyFilters = (nextRange: string, nextVehicleId: string) => {
        router.get(
            '/fuel',
            {
                range: nextRange,
                vehicle_id: nextVehicleId === 'all' ? undefined : nextVehicleId,
            },
            { preserveState: true, preserveScroll: true }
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
    
    const { can } = usePermission();

    return (
        <CompanyLayout title="Fuel Monitoring">
            <Head title="Fuel Monitoring" />

            {/* Top Filter & Action Bar */}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={filters.range}
                        onValueChange={(val) =>
                            applyFilters(val, filters.vehicleId ? String(filters.vehicleId) : 'all')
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
                        <SelectTrigger className="w-[210px]">
                            <SelectValue placeholder="All Vehicles" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Fleet Vehicles</SelectItem>
                            {vehicles.map((v) => (
                                <SelectItem key={v.id} value={String(v.id)}>
                                    {v.plate} {v.label ? `(${v.label})` : ''}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {can('fuel.create') ? (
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
                                            <SelectTrigger>
                                                <SelectValue placeholder="Select vehicle" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {vehicles.map((v) => (
                                                    <SelectItem key={v.id} value={String(v.id)}>
                                                        {v.plate} {v.label ? `— ${v.label}` : ''}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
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
                                                onValueChange={(v) => form.setData('vendor_id', v === 'none' ? '' : v)}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue placeholder="Optional vendor" />
                                                </SelectTrigger>
                                                <SelectContent>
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
                                    <Button type="button" variant="outline" onClick={() => setOpenLogDialog(false)}>
                                        Cancel
                                    </Button>
                                    <Button type="submit" disabled={form.processing}>
                                        Save Entry
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                ) : null}
            </div>

            {/* 4 Telemetry + Financial KPI Cards (FM-01, FM-02, FM-03) */}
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
                                'CAN telemetry fuel burn tracked'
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

            {/* FM-02 Chart + FM-03 Driver Behavior Insights */}
            <div className="grid gap-4 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader>
                        <CardTitle className="text-base">Fuel Purchased vs. CAN Telemetry Burned</CardTitle>
                        <CardDescription>
                            Daily comparison of logged refueling receipts against actual engine fuel consumption (L)
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="h-[280px]">
                        <ResponsiveContainer width="100%" height="100%">
                            <BarChart data={dailyChart}>
                                <CartesianGrid strokeDasharray="3 3" className="stroke-border" />
                                <XAxis dataKey="date" tick={{ fontSize: 11 }} />
                                <YAxis tick={{ fontSize: 11 }} unit=" L" />
                                <Tooltip />
                                <Legend />
                                <Bar
                                    dataKey="purchasedLitres"
                                    name="Purchased (Receipts)"
                                    fill="#0f172a"
                                    radius={[4, 4, 0, 0]}
                                />
                                <Bar
                                    dataKey="burnedLitres"
                                    name="Burned (CAN Telemetry)"
                                    fill="#16a34a"
                                    radius={[4, 4, 0, 0]}
                                />
                            </BarChart>
                        </ResponsiveContainer>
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
                                        <span>Idle: {formatDurationMinutes(driver.idleMinutes)} ({driver.idleWasteLitres} L)</span>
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

            {/* Per-Vehicle Efficiency & Reconciliation Breakdown (FM-01 & FM-02) */}
            <Card className="overflow-hidden py-0">
                <CardHeader className="border-b py-4">
                    <CardTitle className="text-base">Vehicle Efficiency &amp; Receipt Reconciliation</CardTitle>
                    <CardDescription>
                        Compare purchased fuel against telematics distance, CAN fuel burned, live tank levels, and idle cost
                    </CardDescription>
                </CardHeader>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-6 py-3 font-medium">Vehicle</th>
                                <th className="px-6 py-3 font-medium">Live Tank</th>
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
                                        <p className="font-medium text-foreground">{row.plate}</p>
                                        <p className="text-xs text-muted-foreground">{row.label}</p>
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.liveFuelLitres !== null
                                            ? `${row.liveFuelLitres} L${row.liveFuelPercent !== null ? ` (${row.liveFuelPercent}%)` : ''}`
                                            : row.liveFuelPercent !== null
                                              ? `${row.liveFuelPercent}%`
                                              : '—'}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.distanceKm.toLocaleString()} km
                                    </td>
                                    <td className="px-6 py-3 text-foreground">
                                        {row.purchasedLitres.toFixed(1)} L
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {row.burnedLitres > 0 ? `${row.burnedLitres.toFixed(1)} L` : '—'}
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
                                                    {row.varianceLitres > 0 ? `+${row.varianceLitres}` : row.varianceLitres} L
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
                                    <td colSpan={8} className="px-6 py-8 text-center text-muted-foreground">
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
                                        {can('fuel.delete') ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => deleteEntry(entry.id)}
                                                title="Delete entry"
                                            >
                                                <Trash2 className="size-4 text-muted-foreground hover:text-destructive" />
                                            </Button>
                                        ) : null}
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