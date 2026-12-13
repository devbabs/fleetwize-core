import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import CompanyLayout from '@/layouts/company/company-layout';
import { X } from 'lucide-react';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { Paginated } from '@/types/pagination';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

import {
    ALARM_SUBTYPE_DEFINITIONS,
    EVENT_DEFINITIONS,
    getEventTypeLabel,
    resolveEventDefinition,
    type AlarmDefinition,
} from '@/lib/alarm-definition';

import { usePermission } from '@/hooks/use-permission';

type AlarmEvent = {
    id: number;
    vehicle: string;
    vehicleId: number;
    eventType: string;
    alarm: string | null;
    logTime: string | null;
    acknowledgedAt?: string | null;
    attributes: Record<string, unknown>;
};

type VehicleOption = {
    id: number;
    license_plate: string;
};

type Filters = {
    vehicle_id?: string | null;
    event_type?: string | null;
    priority?: string | null;
    date_from?: string | null;
    date_to?: string | null;
};

type Props = {
    events: PaginatedResponse<AlarmEvent>;
    vehicles: VehicleOption[];
    eventTypes: string[];
    filters: Filters;
};

function severityBadge(severity: AlarmDefinition['severity'], label: string) {
    if (severity === 'critical') {
        return <Badge variant="destructive">{label}</Badge>;
    }
    if (severity === 'warning') {
        return <Badge variant="secondary">{label}</Badge>;
    }
    return <Badge variant="outline">{label}</Badge>;
}

//end of new type for alarm definitions

const ROUTINE_EVENT_TYPES = new Set([
    'ignitionOn',
    'ignitionOff',
    'deviceMoving',
    'deviceStopped',
    'deviceOnline',
    'deviceOffline',
    'queuedCommandSent',
    'commandResult',
]);

const eventTypeLabels: Record<string, string> = {
    ignitionOn: 'Ignition On',
    ignitionOff: 'Ignition Off',
    deviceMoving: 'Vehicle Moving',
    deviceStopped: 'Vehicle Stopped',
    deviceOverspeed: 'Overspeeding',
    alarm: 'Alarm',
    geofenceBreach: 'Geo Fence Breach',
    geofenceEnter: 'Geofence Enter',
    geofenceExit: 'Geofence Exit',
    maintenance: 'Maintenance',
    maintenanceDueSoon: 'Maintenance Due Soon',
    maintenanceOverdue: 'Maintenance Overdue',
    documentExpiringSoon: 'Document Expiring Soon',
    documentExpired: 'Document Expired',
    queuedCommandSent: 'Command Queued',
};

function formatDateTime(value: string | null) {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleString(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    });
}

function eventTypeBadge(eventType: string) {
    switch (eventType) {
        case 'geofenceBreach':
            return <Badge variant="destructive">Geo Fence Breach</Badge>;

        case 'maintenanceOverdue':
            return <Badge variant="destructive">Maintenance Overdue</Badge>;

        case 'maintenanceDueSoon':
            return <Badge variant="secondary">Maintenance Due Soon</Badge>;

        case 'documentExpired':
            return <Badge variant="destructive">Document Expired</Badge>;

        case 'documentExpiringSoon':
            return <Badge variant="secondary">Document Expiring Soon</Badge>;

        case 'alarm':
            return <Badge variant="destructive">Alarm</Badge>;

        case 'deviceOverspeed':
            return <Badge variant="destructive">Overspeeding</Badge>;

        case 'geofenceExit':
            return <Badge variant="secondary">Geofence Exit</Badge>;

        case 'geofenceEnter':
            return <Badge variant="outline">Geofence Enter</Badge>;

        case 'maintenance':
            return <Badge variant="secondary">Maintenance</Badge>;

        default:
            return <Badge variant="outline">{eventTypeLabels[eventType] ?? eventType}</Badge>;
    }
}

function AcknowledgeButton({ eventId }: { eventId: number }) {
    const [loading, setLoading] = useState(false);

    const { can } = usePermission();

    if (!can('alarms.acknowledge')) {
        return null;
    }

    return (
        <Button
            size="sm"
            variant="outline"
            loading={loading}
            onClick={() => {
                setLoading(true);

                router.patch(
                    `/alarms/${eventId}/clear`,
                    {},
                    {
                        preserveScroll: true,
                        onFinish: () => setLoading(false),
                    },
                );
            }}
        >
            Acknowledge
        </Button>
    );
}

export default function AlarmsIndex({
    events,
    vehicles,
    eventTypes,
    filters,
}: Props) {
    console.log('vehicles:', vehicles);
    console.log('eventTypes:', eventTypes);
    console.log('filters:', filters);

    const applyFilters = (next: Partial<Filters>) => {
        const merged: Filters = {
            vehicle_id: filters.vehicle_id ?? null,
            event_type: filters.event_type ?? null,
            priority: filters.priority ?? null,
            date_from: filters.date_from ?? null,
            date_to: filters.date_to ?? null,
            ...next,
        };

        router.get(
            '/alarms',
            {
                vehicle_id: merged.vehicle_id || undefined,
                event_type: merged.event_type || undefined,
                priority: merged.priority || undefined,
                date_from: merged.date_from || undefined,
                date_to: merged.date_to || undefined,
            },
            {
                preserveState: true,
                replace: true,
            },
        );
    };

    const hasActiveFilters = Boolean(
        filters.vehicle_id ||
            filters.event_type ||
            filters.priority ||
            filters.date_from ||
            filters.date_to,
    );

    return (
        <CompanyLayout title="Alarms & Alerts">
            <Head title="Alarms & Alerts" />

            <div className="mb-4 flex flex-wrap items-end gap-3">
                <div className="grid gap-1.5">
                    <Label htmlFor="filter-vehicle" className="text-xs text-muted-foreground">
                        Vehicle
                    </Label>
                    <Select
                        value={filters.vehicle_id ? String(filters.vehicle_id) : 'all'}
                        onValueChange={(value) =>
                            applyFilters({
                                vehicle_id: value === 'all' ? null : value,
                            })
                        }
                    >
                        <SelectTrigger id="filter-vehicle" className="w-[200px]">
                            <SelectValue placeholder="All Vehicles" />
                        </SelectTrigger>

                        <SelectContent className="z-[9999]">
                            <SelectItem value="all">All Vehicles</SelectItem>

                            {vehicles.map((vehicle) => (
                                <SelectItem
                                    key={vehicle.id}
                                    value={String(vehicle.id)}
                                >
                                    {vehicle.license_plate}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="filter-priority" className="text-xs text-muted-foreground">
                        Priority Level
                    </Label>
                    <Select
                        value={filters.priority ?? 'all'}
                        onValueChange={(value) =>
                            applyFilters({
                                priority: value === 'all' ? null : value,
                                event_type: null,
                            })
                        }
                    >
                        <SelectTrigger id="filter-priority" className="w-[220px]">
                            <SelectValue placeholder="All Priorities" />
                        </SelectTrigger>

                        <SelectContent className="z-[9999]">
                            <SelectItem value="all">All Priorities</SelectItem>
                            <SelectItem value="crucial">Crucial (Critical &amp; Warning)</SelectItem>
                            <SelectItem value="critical">Critical</SelectItem>
                            <SelectItem value="warning">Warning</SelectItem>
                            <SelectItem value="info">Info / Routine</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="filter-event-type" className="text-xs text-muted-foreground">
                        Single Event Type
                    </Label>
                    <Select
                        value={filters.event_type ?? 'all'}
                        onValueChange={(value) =>
                            applyFilters({
                                event_type: value === 'all' ? null : value,
                                priority: null,
                            })
                        }
                    >
                        <SelectTrigger id="filter-event-type" className="w-[220px]">
                            <SelectValue placeholder="All Event Types" />
                        </SelectTrigger>

                        <SelectContent className="z-[9999]">
                            <SelectItem value="all">All Event Types</SelectItem>

                            {eventTypes.map((type) => (
                                <SelectItem key={type} value={type}>
                                    {getEventTypeLabel(type)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="filter-date-from" className="text-xs text-muted-foreground">
                        From Date
                    </Label>
                    <Input
                        id="filter-date-from"
                        type="date"
                        className="w-[160px]"
                        value={filters.date_from ?? ''}
                        max={filters.date_to ?? undefined}
                        onChange={(e) =>
                            applyFilters({
                                date_from: e.target.value || null,
                            })
                        }
                    />
                </div>

                <div className="grid gap-1.5">
                    <Label htmlFor="filter-date-to" className="text-xs text-muted-foreground">
                        To Date
                    </Label>
                    <Input
                        id="filter-date-to"
                        type="date"
                        className="w-[160px]"
                        value={filters.date_to ?? ''}
                        min={filters.date_from ?? undefined}
                        onChange={(e) =>
                            applyFilters({
                                date_to: e.target.value || null,
                            })
                        }
                    />
                </div>

                {hasActiveFilters ? (
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        className="h-9"
                        onClick={() =>
                            applyFilters({
                                vehicle_id: null,
                                event_type: null,
                                priority: null,
                                date_from: null,
                                date_to: null,
                            })
                        }
                    >
                        <X className="mr-1 size-4" />
                        Clear filters
                    </Button>
                ) : null}
            </div>
            
            <Card className="overflow-hidden py-0">
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-6 py-3 font-medium">Event / Alarm</th>
                                <th className="px-6 py-3 font-medium">Logged</th>
                                <th className="px-6 py-3 font-medium">Vehicle</th>
                                <th className="px-6 py-3 font-medium">Alarm Sub-Type</th>
                                <th className="px-6 py-3 font-medium">Meaning &amp; Trigger Condition</th>
                                <th className="px-6 py-3 text-right font-medium">Action</th>
                            </tr>
                        </thead>

                        <tbody className="divide-y divide-border">
                            {events.data.map((event) => {
                                const def = resolveEventDefinition(event);
                                const eventTypeLabel =
                                    EVENT_DEFINITIONS[event.eventType]?.label ?? event.eventType;
                                const isRoutine = ROUTINE_EVENT_TYPES.has(event.eventType);

                                return (
                                    <tr key={event.id}>
                                        <td className="px-6 py-3">
                                            {severityBadge(def.severity, eventTypeLabel)}
                                        </td>

                                        <td className="px-6 py-3 whitespace-nowrap text-muted-foreground">
                                            {formatDateTime(event.logTime)}
                                        </td>

                                        <td className="px-6 py-3 font-medium text-foreground">
                                            {event.vehicle}
                                        </td>

                                        <td className="px-6 py-3 font-medium text-foreground">
                                            {event.alarm
                                                ? (ALARM_SUBTYPE_DEFINITIONS[event.alarm]?.label ?? event.alarm)
                                                : '—'}
                                        </td>

                                        <td className="px-6 py-3">
                                            <p className="font-medium text-foreground">
                                                {def.meaning}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                Trigger: {def.trigger}
                                                {event.attributes?.message
                                                    ? ` (${String(event.attributes.message)})`
                                                    : ''}
                                            </p>
                                        </td>

                                        <td className="px-6 py-3 text-right whitespace-nowrap">
                                            {isRoutine ? (
                                                <span className="text-xs text-muted-foreground">—</span>
                                            ) : event.acknowledgedAt ? (
                                                <Badge variant="outline">Acknowledged</Badge>
                                            ) : (
                                                <AcknowledgeButton eventId={event.id} />
                                            )}
                                        </td>
                                    </tr>
                                );
                            })}

                            {events.data.length === 0 ? (
                                <tr>
                                    <td
                                        colSpan={6}
                                        className="px-6 py-10 text-center text-muted-foreground"
                                    >
                                        No events logged yet.
                                    </td>
                                </tr>
                            ) : null}
                        </tbody>
                    </table>
                </div>

                <Pagination
                    links={events.links}
                    from={events.from}
                    to={events.to}
                    total={events.total}
                />
            </Card>

        </CompanyLayout>
    );
}
