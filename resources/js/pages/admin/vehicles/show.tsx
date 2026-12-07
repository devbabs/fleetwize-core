import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    BatteryCharging,
    ExternalLink,
    FileText,
    Fuel,
    Gauge,
    MapPin,
    Navigation,
    Radio,
    ShieldAlert,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/admin/admin-layout';
import { getEventTypeLabel } from '@/lib/alarm-definitions';

type TabKey = 'overview' | 'trips' | 'alerts' | 'compliance';

interface LiveState {
    latitude: number | null;
    longitude: number | null;
    speed: number | null;
    heading: number | null;
    ignition_on: boolean | null;
    fuel_level: number | null;
    battery_voltage: number | null;
    odometer: number | null;
    coolant_temp: number | null;
    dtc_count: number | null;
    dtc_codes: string | null;
    protocol: string | null;
    unique_id: string | null;
    reported_at: string | null;
}

interface TripRow {
    id: number;
    start_time: string | null;
    end_time: string | null;
    distance_km: number | null;
    duration_seconds: number | null;
    average_speed: number | null;
    max_speed: number | null;
    fuel_consumed: number | null;
    start_address: string | null;
    end_address: string | null;
}

interface FaultRow {
    id: number;
    obd_code: string | null;
    meaning: string | null;
    severity: number | string | null;
    log_time: string | null;
    cleared_at: string | null;
}

interface AlarmRow {
    id: number;
    alarm_type: string;
    alarm_description: string | null;
    description: string | null;
    gps_time: string | null;
    acknowledged_at: string | null;
}

interface VehicleDocRow {
    id: number;
    document_number: string | null;
    expires_at: string | null;
    status: string | null;
    document?: { name: string | null } | null;
}

interface ServiceRow {
    id: number;
    title: string | null;
    service_type: string | null;
    starts_at: string | null;
    status: string | null;
}

interface Props {
    vehicle: {
        id: number;
        company: { id: number; name: string; slug: string } | null;
        name: string | null;
        licensePlate: string | null;
        make: string | null;
        model: string | null;
        year: number | null;
        category: string | null;
        status: string | null;
        mileage: number | null;
        vin: string | null;
        trackerImei: string | null;
        trackerPhoneNumber: string | null;
        traccarDeviceId: number | null;
        isOnline: boolean;
        liveState: LiveState | null;
        trips: TripRow[];
        faults: FaultRow[];
        alarms: AlarmRow[];
        documents: VehicleDocRow[];
        serviceEntries: ServiceRow[];
    };
}

function formatDateTime(value: string | null | undefined): string {
    if (!value) return '—';
    return new Date(value).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function formatDuration(seconds: number | null): string {
    if (!seconds || seconds <= 0) return '—';
    const hrs = Math.floor(seconds / 3600);
    const mins = Math.floor((seconds % 3600) / 60);
    return hrs > 0 ? `${hrs}h ${mins}m` : `${mins}m`;
}

export default function AdminVehicleShow({ vehicle }: Props) {
    const [tab, setTab] = useState<TabKey>('overview');
    const state = vehicle.liveState;

    const liveOdometer = Math.round(Number(state?.odometer ?? vehicle.mileage ?? 0));
    const speed = Number(state?.speed ?? 0);
    const connectivityLabel = !vehicle.isOnline
        ? 'Offline'
        : speed > 5
          ? 'Moving'
          : state?.ignition_on
            ? 'Online - Idle'
            : 'Idle';

    const tabs: { key: TabKey; label: string; count?: number }[] = [
        { key: 'overview', label: 'Live Telemetry & Specs' },
        { key: 'trips', label: 'Recent Trips', count: vehicle.trips.length },
        { key: 'alerts', label: 'Alarms & OBD Faults', count: vehicle.alarms.length + vehicle.faults.length },
        { key: 'compliance', label: 'Documents & Service', count: vehicle.documents.length + vehicle.serviceEntries.length },
    ];

    return (
        <AdminLayout title={vehicle.licensePlate ?? vehicle.name ?? `Vehicle #${vehicle.id}`}>
            <Head title={`${vehicle.licensePlate ?? 'Vehicle'} — Admin`} />

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="-ml-2 mb-1">
                            <Link href="/admin/vehicles">
                                <ArrowLeft className="mr-1.5 size-4" />
                                Back to All Vehicles
                            </Link>
                        </Button>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="text-2xl font-bold tracking-tight">
                                {vehicle.licensePlate ?? vehicle.name ?? `Vehicle #${vehicle.id}`}
                            </h1>
                            <Badge variant={connectivityLabel === 'Moving' ? 'default' : 'outline'}>
                                {connectivityLabel}
                            </Badge>
                            {vehicle.category && (
                                <Badge variant="secondary" className="capitalize">
                                    {vehicle.category}
                                </Badge>
                            )}
                        </div>

                        <p className="mt-1 text-sm text-muted-foreground">
                            {[vehicle.year, vehicle.make, vehicle.model].filter(Boolean).join(' ') || 'Vehicle'} ·{' '}
                            {vehicle.company ? (
                                <Link
                                    href={`/admin/companies/${vehicle.company.id}`}
                                    className="font-medium text-foreground hover:underline"
                                >
                                    {vehicle.company.name}
                                </Link>
                            ) : (
                                'Unassigned Company'
                            )}
                        </p>
                    </div>

                    {vehicle.company && (
                        <div className="flex flex-wrap gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link href={`/admin/companies/${vehicle.company.id}`}>
                                    Company 360° Hub
                                </Link>
                            </Button>
                            <Button
                                size="sm"
                                className="gap-1.5 bg-brand-navy text-white hover:bg-brand-navy/90 dark:bg-brand-green dark:text-brand-navy"
                                onClick={() => router.post(`/admin/companies/${vehicle.company!.id}/impersonate`)}
                            >
                                <ExternalLink className="size-4" />
                                Open Company Portal
                            </Button>
                        </div>
                    )}
                </div>

                {/* Live Telemetry Cards */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Live Speed
                                <Navigation className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">{speed.toFixed(0)} km/h</div>
                            <p className="text-xs text-muted-foreground">
                                Ignition: {state?.ignition_on ? 'ON' : 'OFF'}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Odometer
                                <Gauge className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {liveOdometer.toLocaleString()} km
                            </div>
                            <p className="text-xs text-muted-foreground">CAN / GPS synced</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Fuel Level
                                <Fuel className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {state?.fuel_level !== null && state?.fuel_level !== undefined
                                    ? `${Number(state.fuel_level).toFixed(0)}%`
                                    : '—'}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Coolant: {state?.coolant_temp ? `${state.coolant_temp}°C` : '—'}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Battery Voltage
                                <BatteryCharging className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                {state?.battery_voltage ? `${Number(state.battery_voltage).toFixed(1)} V` : '—'}
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Active DTCs: {state?.dtc_count ?? 0}
                            </p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Last Heartbeat
                                <Radio className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-sm font-semibold">{formatDateTime(state?.reported_at)}</div>
                            <p className="mt-1 font-mono text-xs text-muted-foreground">
                                {state?.protocol ? state.protocol.toUpperCase() : 'No protocol'}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                {/* Tab Bar */}
                <div className="flex flex-wrap gap-1.5 rounded-lg border bg-muted/40 p-1">
                    {tabs.map((t) => (
                        <Button
                            key={t.key}
                            type="button"
                            size="sm"
                            variant={tab === t.key ? 'default' : 'ghost'}
                            onClick={() => setTab(t.key)}
                        >
                            {t.label}
                            {t.count !== undefined && (
                                <span className="ml-1.5 rounded bg-background/20 px-1.5 py-0.5 text-[11px]">
                                    {t.count}
                                </span>
                            )}
                        </Button>
                    ))}
                </div>

                {/* Tab: Overview */}
                {tab === 'overview' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Hardware & Traccar Binding</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-2 gap-4 text-sm">
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Tracker IMEI</dt>
                                        <dd className="mt-1 font-mono font-medium">
                                            {vehicle.trackerImei ?? 'Unlinked'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Traccar Device ID</dt>
                                        <dd className="mt-1 font-mono font-medium">
                                            {vehicle.traccarDeviceId ?? '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">SIM Phone Number</dt>
                                        <dd className="mt-1 font-medium">{vehicle.trackerPhoneNumber ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">VIN / Chassis</dt>
                                        <dd className="mt-1 font-mono text-xs">{vehicle.vin ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Coordinates</dt>
                                        <dd className="mt-1 flex items-center gap-1 font-mono text-xs">
                                            <MapPin className="size-3.5 text-muted-foreground" />
                                            {state?.latitude && state?.longitude
                                                ? `${Number(state.latitude).toFixed(5)}, ${Number(state.longitude).toFixed(5)}`
                                                : 'No GPS fix'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Raw DTC Codes</dt>
                                        <dd className="mt-1 font-mono text-xs">{state?.dtc_codes || 'None'}</dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Vehicle Asset Profile</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <dl className="grid grid-cols-2 gap-4 text-sm">
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Display Name</dt>
                                        <dd className="mt-1 font-medium">{vehicle.name ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">License Plate</dt>
                                        <dd className="mt-1 font-medium">{vehicle.licensePlate ?? '—'}</dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Make & Model</dt>
                                        <dd className="mt-1 font-medium">
                                            {[vehicle.make, vehicle.model].filter(Boolean).join(' ') || '—'}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt className="text-xs text-muted-foreground">Operational Status</dt>
                                        <dd className="mt-1 capitalize">{vehicle.status ?? 'active'}</dd>
                                    </div>
                                </dl>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab: Trips */}
                {tab === 'trips' && (
                    <Card className="overflow-hidden py-0">
                        <CardHeader className="border-b py-4">
                            <CardTitle>Last 20 Recorded Trips</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Start / End</th>
                                            <th className="p-3 text-left">Route</th>
                                            <th className="p-3 text-right">Distance</th>
                                            <th className="p-3 text-right">Duration</th>
                                            <th className="p-3 text-right">Max Speed</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {vehicle.trips.length === 0 ? (
                                            <tr>
                                                <td colSpan={5} className="p-8 text-center text-muted-foreground">
                                                    No trips recorded for this vehicle.
                                                </td>
                                            </tr>
                                        ) : (
                                            vehicle.trips.map((trip) => (
                                                <tr key={trip.id}>
                                                    <td className="p-3 whitespace-nowrap text-xs">
                                                        <div className="font-medium">{formatDateTime(trip.start_time)}</div>
                                                        <div className="text-muted-foreground">{formatDateTime(trip.end_time)}</div>
                                                    </td>
                                                    <td className="p-3 text-xs">
                                                        <div className="truncate max-w-xs">{trip.start_address ?? '—'}</div>
                                                        <div className="truncate max-w-xs text-muted-foreground">
                                                            → {trip.end_address ?? '—'}
                                                        </div>
                                                    </td>
                                                    <td className="p-3 text-right tabular-nums">
                                                        {trip.distance_km ? `${Number(trip.distance_km).toFixed(1)} km` : '—'}
                                                    </td>
                                                    <td className="p-3 text-right tabular-nums">
                                                        {formatDuration(trip.duration_seconds)}
                                                    </td>
                                                    <td className="p-3 text-right tabular-nums">
                                                        {trip.max_speed ? `${Number(trip.max_speed).toFixed(0)} km/h` : '—'}
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Tab: Alerts & Faults */}
                {tab === 'alerts' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card className="overflow-hidden py-0">
                            <CardHeader className="border-b py-4">
                                <CardTitle className="flex items-center gap-2">
                                    <ShieldAlert className="size-4" />
                                    Alarms & Events
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Event</th>
                                            <th className="p-3 text-left">Time</th>
                                            <th className="p-3 text-left">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {vehicle.alarms.length === 0 ? (
                                            <tr>
                                                <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                    No alarms recorded.
                                                </td>
                                            </tr>
                                        ) : (
                                            vehicle.alarms.map((a) => (
                                                <tr key={a.id}>
                                                    <td className="p-3">
                                                        <div className="font-medium">{getEventTypeLabel(a.alarm_type)}</div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {a.alarm_description ?? a.description ?? '—'}
                                                        </div>
                                                    </td>
                                                    <td className="p-3 text-xs text-muted-foreground whitespace-nowrap">
                                                        {formatDateTime(a.gps_time)}
                                                    </td>
                                                    <td className="p-3">
                                                        <Badge variant={a.acknowledged_at ? 'secondary' : 'destructive'}>
                                                            {a.acknowledged_at ? 'Acknowledged' : 'Open'}
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>

                        <Card className="overflow-hidden py-0">
                            <CardHeader className="border-b py-4">
                                <CardTitle className="flex items-center gap-2">
                                    <AlertTriangle className="size-4" />
                                    OBD-II / CAN Faults
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">DTC Code</th>
                                            <th className="p-3 text-left">Logged</th>
                                            <th className="p-3 text-left">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {vehicle.faults.length === 0 ? (
                                            <tr>
                                                <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                    No faults logged.
                                                </td>
                                            </tr>
                                        ) : (
                                            vehicle.faults.map((f) => (
                                                <tr key={f.id}>
                                                    <td className="p-3">
                                                        <div className="font-mono font-semibold">{f.obd_code ?? '—'}</div>
                                                        <div className="text-xs text-muted-foreground">{f.meaning ?? '—'}</div>
                                                    </td>
                                                    <td className="p-3 text-xs text-muted-foreground whitespace-nowrap">
                                                        {formatDateTime(f.log_time)}
                                                    </td>
                                                    <td className="p-3">
                                                        <Badge variant={f.cleared_at ? 'secondary' : 'destructive'}>
                                                            {f.cleared_at ? 'Cleared' : 'Active'}
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab: Compliance & Service */}
                {tab === 'compliance' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card className="overflow-hidden py-0">
                            <CardHeader className="border-b py-4">
                                <CardTitle className="flex items-center gap-2">
                                    <FileText className="size-4" />
                                    Compliance Documents
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Document</th>
                                            <th className="p-3 text-left">Expires</th>
                                            <th className="p-3 text-left">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {vehicle.documents.length === 0 ? (
                                            <tr>
                                                <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                    No documents uploaded.
                                                </td>
                                            </tr>
                                        ) : (
                                            vehicle.documents.map((doc) => (
                                                <tr key={doc.id}>
                                                    <td className="p-3">
                                                        <div className="font-medium">{doc.document?.name ?? 'Document'}</div>
                                                        <div className="text-xs text-muted-foreground">
                                                            {doc.document_number ?? '—'}
                                                        </div>
                                                    </td>
                                                    <td className="p-3 text-xs">{doc.expires_at ?? '—'}</td>
                                                    <td className="p-3">
                                                        <Badge variant="outline" className="capitalize">
                                                            {doc.status ?? 'valid'}
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>

                        <Card className="overflow-hidden py-0">
                            <CardHeader className="border-b py-4">
                                <CardTitle className="flex items-center gap-2">
                                    <Wrench className="size-4" />
                                    Service Entries
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Service</th>
                                            <th className="p-3 text-left">Date</th>
                                            <th className="p-3 text-left">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {vehicle.serviceEntries.length === 0 ? (
                                            <tr>
                                                <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                    No service entries found.
                                                </td>
                                            </tr>
                                        ) : (
                                            vehicle.serviceEntries.map((s) => (
                                                <tr key={s.id}>
                                                    <td className="p-3 font-medium">
                                                        {s.title ?? s.service_type ?? 'Scheduled Service'}
                                                    </td>
                                                    <td className="p-3 text-xs">{s.starts_at ?? '—'}</td>
                                                    <td className="p-3 capitalize">{s.status ?? 'scheduled'}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>
                )}
            </div>
        </AdminLayout>
    );
}