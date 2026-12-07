import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    ExternalLink,
    Fuel,
    Power,
    ShieldAlert,
    Truck,
    Users,
} from 'lucide-react';
import { useState } from 'react';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AdminLayout from '@/layouts/admin/admin-layout';

type TabKey = 'vehicles' | 'alarms' | 'fuel' | 'staff' | 'logs';

interface Props {
    company: {
        id: number;
        name: string;
        slug: string;
        email: string | null;
        phone: string | null;
        website: string | null;
        isActive: boolean;
        createdAt: string | null;
        portalUrl: string;
    };
    stats: {
        totalVehicles: number;
        movingNow: number;
        openAlarms: number;
        openFaults: number;
        fuelCost30d: number;
        fuelLitres30d: number;
        staffCount: number;
    };
    vehicles: Array<{
        id: number;
        name: string | null;
        licensePlate: string | null;
        make: string | null;
        model: string | null;
        category: string | null;
        vin: string | null;
        trackerImei: string | null;
        connectivity: string;
        speed: number;
        batteryVoltage: number | null;
        reportedAt: string | null;
    }>;
    alarms: Array<{
        id: number;
        vehicle: string;
        eventType: string;
        description: string | null;
        logTime: string | null;
        acknowledgedAt: string | null;
    }>;
    faults: Array<{
        id: number;
        vehicle: string;
        code: string;
        meaning: string | null;
        severity: string | null;
        logTime: string | null;
        clearedAt: string | null;
    }>;
    fuelEntries: Array<{
        id: number;
        vehicle: string;
        date: string | null;
        litres: number;
        totalCost: number;
    }>;
    serviceEntries: Array<{
        id: number;
        vehicle: string;
        title: string;
        startsAt: string | null;
        status: string;
    }>;
    staff: Array<{
        id: number;
        name: string;
        email: string;
        role: string;
        isContactPerson: boolean;
    }>;
    auditLogs: Array<{
        id: number;
        event: string;
        description: string;
        actor: string;
        createdAt: string | null;
    }>;
}

export default function CompanyShow({
    company,
    stats,
    vehicles,
    alarms,
    faults,
    fuelEntries,
    serviceEntries,
    staff,
    auditLogs,
}: Props) {
    const [activeTab, setActiveTab] = useState<TabKey>('vehicles');

    const handleImpersonate = () => {
        router.post(`/admin/companies/${company.id}/impersonate`);
    };

    const handleToggleStatus = () => {
        router.patch(`/admin/companies/${company.id}/status`, {}, { preserveScroll: true });
    };

    const tabs: { key: TabKey; label: string; count?: number }[] = [
        { key: 'vehicles', label: 'Vehicles & Trackers', count: vehicles.length },
        { key: 'alarms', label: 'Alarms & Faults', count: alarms.length + faults.length },
        { key: 'fuel', label: 'Fuel & Maintenance', count: fuelEntries.length + serviceEntries.length },
        { key: 'staff', label: 'Staff & Roles', count: staff.length },
        { key: 'logs', label: 'Audit Logs', count: auditLogs.length },
    ];

    return (
        <AdminLayout title={company.name}>
            <Head title={`${company.name} — Admin`} />

            <div className="space-y-6">
                {/* Header & Primary Actions */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="-ml-2 mb-1">
                            <Link href="/admin/companies">
                                <ArrowLeft className="mr-1.5 size-4" />
                                Back to Companies
                            </Link>
                        </Button>

                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="text-2xl font-bold tracking-tight">{company.name}</h1>
                            <Badge variant={company.isActive ? 'default' : 'destructive'}>
                                {company.isActive ? 'Active' : 'Suspended'}
                            </Badge>
                            <span className="text-xs text-muted-foreground">
                                {company.slug}.fleetwize.io
                            </span>
                        </div>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {company.email ?? 'No email'} · {company.phone ?? 'No phone'} · Joined {company.createdAt ?? '—'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            className="gap-1.5"
                            onClick={handleToggleStatus}
                        >
                            <Power className="size-4" />
                            {company.isActive ? 'Suspend Tenant' : 'Activate Tenant'}
                        </Button>

                        <Button
                            type="button"
                            className="gap-1.5 bg-brand-navy text-white hover:bg-brand-navy/90 dark:bg-brand-green dark:text-brand-navy"
                            onClick={handleImpersonate}
                        >
                            <ExternalLink className="size-4" />
                            Open Company Portal
                        </Button>
                    </div>
                </div>

                {/* Top KPIs */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Fleet Size
                                <Truck className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">{stats.totalVehicles}</div>
                            <p className="text-xs text-brand-green">{stats.movingNow} moving now</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Open Alarms
                                <ShieldAlert className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums text-amber-600">{stats.openAlarms}</div>
                            <p className="text-xs text-muted-foreground">Unacknowledged</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Open OBD Faults
                                <AlertTriangle className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums text-destructive">{stats.openFaults}</div>
                            <p className="text-xs text-muted-foreground">Active DTC codes</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                30-Day Fuel Spend
                                <Fuel className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">
                                ₦{stats.fuelCost30d.toLocaleString()}
                            </div>
                            <p className="text-xs text-muted-foreground">{stats.fuelLitres30d} L logged</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center justify-between text-xs font-medium uppercase text-muted-foreground">
                                Staff Accounts
                                <Users className="size-4" />
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">{stats.staffCount}</div>
                            <p className="text-xs text-muted-foreground">Active workspace users</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Section Switcher */}
                <div className="flex flex-wrap gap-1.5 rounded-lg border bg-muted/40 p-1">
                    {tabs.map((tab) => (
                        <Button
                            key={tab.key}
                            type="button"
                            size="sm"
                            variant={activeTab === tab.key ? 'default' : 'ghost'}
                            onClick={() => setActiveTab(tab.key)}
                        >
                            {tab.label}
                            {tab.count !== undefined && (
                                <span className="ml-1.5 rounded bg-background/20 px-1.5 py-0.5 text-[11px]">
                                    {tab.count}
                                </span>
                            )}
                        </Button>
                    ))}
                </div>

                {/* Tab 1: Vehicles & Trackers */}
                {activeTab === 'vehicles' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Company Vehicles & Telemetry</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Plate / Name</th>
                                            <th className="p-3 text-left">Make / Model</th>
                                            <th className="p-3 text-left">Tracker IMEI</th>
                                            <th className="p-3 text-left">Status</th>
                                            <th className="p-3 text-right">Speed</th>
                                            <th className="p-3 text-right">Battery</th>
                                            <th className="p-3 text-right">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {vehicles.length === 0 ? (
                                            <tr>
                                                <td colSpan={7} className="p-8 text-center text-muted-foreground">
                                                    No vehicles registered for this company.
                                                </td>
                                            </tr>
                                        ) : (
                                            vehicles.map((v) => (
                                                <tr key={v.id} className="hover:bg-muted/30">
                                                    <td className="p-3 font-medium">
                                                        <div>{v.licensePlate ?? '—'}</div>
                                                        <div className="text-xs text-muted-foreground">{v.name}</div>
                                                    </td>
                                                    <td className="p-3">
                                                        {[v.make, v.model].filter(Boolean).join(' ') || '—'}
                                                    </td>
                                                    <td className="p-3 font-mono text-xs">{v.trackerImei ?? 'Unlinked'}</td>
                                                    <td className="p-3">
                                                        <Badge variant={v.connectivity === 'Moving' ? 'default' : 'outline'}>
                                                            {v.connectivity}
                                                        </Badge>
                                                    </td>
                                                    <td className="p-3 text-right tabular-nums">{v.speed.toFixed(0)} km/h</td>
                                                    <td className="p-3 text-right tabular-nums">
                                                        {v.batteryVoltage ? `${v.batteryVoltage}V` : '—'}
                                                    </td>
                                                    <td className="p-3 text-right">
                                                        <Button asChild size="sm" variant="outline">
                                                            <Link href={`/admin/vehicles/${v.id}`}>Inspect</Link>
                                                        </Button>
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

                {/* Tab 2: Alarms & Faults */}
                {activeTab === 'alarms' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Recent Alarms</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                                <th className="p-3 text-left">Vehicle</th>
                                                <th className="p-3 text-left">Type / Detail</th>
                                                <th className="p-3 text-left">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {alarms.length === 0 ? (
                                                <tr>
                                                    <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                        No alarms recorded.
                                                    </td>
                                                </tr>
                                            ) : (
                                                alarms.map((a) => (
                                                    <tr key={a.id}>
                                                        <td className="p-3 font-medium whitespace-nowrap">{a.vehicle}</td>
                                                        <td className="p-3">
                                                            <div className="font-medium">{a.eventType}</div>
                                                            <div className="text-xs text-muted-foreground">{a.description}</div>
                                                        </td>
                                                        <td className="p-3">
                                                            <Badge variant={a.acknowledgedAt ? 'secondary' : 'destructive'}>
                                                                {a.acknowledgedAt ? 'Cleared' : 'Open'}
                                                            </Badge>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Recent OBD-II Faults</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead>
                                            <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                                <th className="p-3 text-left">Vehicle</th>
                                                <th className="p-3 text-left">Code & Meaning</th>
                                                <th className="p-3 text-left">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y">
                                            {faults.length === 0 ? (
                                                <tr>
                                                    <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                        No OBD faults recorded.
                                                    </td>
                                                </tr>
                                            ) : (
                                                faults.map((f) => (
                                                    <tr key={f.id}>
                                                        <td className="p-3 font-medium whitespace-nowrap">{f.vehicle}</td>
                                                        <td className="p-3">
                                                            <div className="font-mono font-semibold">{f.code}</div>
                                                            <div className="text-xs text-muted-foreground">{f.meaning ?? '—'}</div>
                                                        </td>
                                                        <td className="p-3">
                                                            <Badge variant={f.clearedAt ? 'secondary' : 'destructive'}>
                                                                {f.clearedAt ? 'Cleared' : 'Active'}
                                                            </Badge>
                                                        </td>
                                                    </tr>
                                                ))
                                            )}
                                        </tbody>
                                    </table>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab 3: Fuel & Maintenance */}
                {activeTab === 'fuel' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle>Recent Fuel Entries</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Date</th>
                                            <th className="p-3 text-left">Vehicle</th>
                                            <th className="p-3 text-right">Litres</th>
                                            <th className="p-3 text-right">Cost</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {fuelEntries.length === 0 ? (
                                            <tr>
                                                <td colSpan={4} className="p-6 text-center text-muted-foreground">
                                                    No fuel entries logged.
                                                </td>
                                            </tr>
                                        ) : (
                                            fuelEntries.map((f) => (
                                                <tr key={f.id}>
                                                    <td className="p-3">{f.date ?? '—'}</td>
                                                    <td className="p-3 font-medium">{f.vehicle}</td>
                                                    <td className="p-3 text-right tabular-nums">{f.litres} L</td>
                                                    <td className="p-3 text-right tabular-nums">₦{f.totalCost.toLocaleString()}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle>Maintenance Schedules</CardTitle>
                            </CardHeader>
                            <CardContent className="p-0">
                                <table className="w-full text-sm">
                                    <thead>
                                        <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                            <th className="p-3 text-left">Vehicle</th>
                                            <th className="p-3 text-left">Service</th>
                                            <th className="p-3 text-left">Date</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y">
                                        {serviceEntries.length === 0 ? (
                                            <tr>
                                                <td colSpan={3} className="p-6 text-center text-muted-foreground">
                                                    No maintenance entries scheduled.
                                                </td>
                                            </tr>
                                        ) : (
                                            serviceEntries.map((s) => (
                                                <tr key={s.id}>
                                                    <td className="p-3 font-medium">{s.vehicle}</td>
                                                    <td className="p-3">{s.title}</td>
                                                    <td className="p-3">{s.startsAt ?? '—'}</td>
                                                </tr>
                                            ))
                                        )}
                                    </tbody>
                                </table>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Tab 4: Staff & Roles */}
                {activeTab === 'staff' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Company Staff & Assigned Roles</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                        <th className="p-3 text-left">Name</th>
                                        <th className="p-3 text-left">Email</th>
                                        <th className="p-3 text-left">Role</th>
                                        <th className="p-3 text-left">Primary Contact</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {staff.map((m) => (
                                        <tr key={m.id}>
                                            <td className="p-3 font-medium">{m.name}</td>
                                            <td className="p-3">{m.email}</td>
                                            <td className="p-3">
                                                <Badge variant="outline">{m.role}</Badge>
                                            </td>
                                            <td className="p-3">{m.isContactPerson ? 'Yes' : 'No'}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}

                {/* Tab 5: Audit Logs */}
                {activeTab === 'logs' && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Recent Activity & Audit Trail</CardTitle>
                        </CardHeader>
                        <CardContent className="p-0">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                        <th className="p-3 text-left">Event</th>
                                        <th className="p-3 text-left">Description</th>
                                        <th className="p-3 text-left">Actor</th>
                                        <th className="p-3 text-left">Time</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {auditLogs.length === 0 ? (
                                        <tr>
                                            <td colSpan={4} className="p-6 text-center text-muted-foreground">
                                                No audit logs recorded yet.
                                            </td>
                                        </tr>
                                    ) : (
                                        auditLogs.map((log) => (
                                            <tr key={log.id}>
                                                <td className="p-3 font-mono text-xs">{log.event}</td>
                                                <td className="p-3">{log.description}</td>
                                                <td className="p-3 text-xs">{log.actor}</td>
                                                <td className="p-3 text-xs text-muted-foreground">
                                                    {log.createdAt ? new Date(log.createdAt).toLocaleString() : '—'}
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AdminLayout>
    );
}