import { Head, Link, router } from '@inertiajs/react';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/admin/admin-layout';
import { getEventTypeLabel } from '@/lib/alarm-definitions';
import type { Paginated } from '@/types/pagination';

interface AlarmRow {
    id: number;
    companyId: number;
    companyName: string;
    vehicleId: number;
    vehicle: string;
    eventType: string;
    description: string | null;
    severity: string;
    logTime: string | null;
    acknowledgedAt: string | null;
}

interface Props {
    alarms: Paginated<AlarmRow>;
    companies: { id: number; name: string }[];
    alarmTypes: string[];
    filters: {
        company_id: string | null;
        alarm_type: string | null;
        status: string;
    };
}

export default function GlobalAlarmsIndex({ alarms, companies, alarmTypes, filters }: Props) {
    const updateFilter = (key: string, value: string) => {
        const params: Record<string, string> = {
            ...(filters.company_id ? { company_id: String(filters.company_id) } : {}),
            ...(filters.alarm_type ? { alarm_type: filters.alarm_type } : {}),
            status: filters.status || 'open',
        };

        if (value === 'all') {
            delete params[key];
        } else {
            params[key] = value;
        }

        router.get('/admin/alarms', params, { preserveState: true, preserveScroll: true });
    };

    return (
        <AdminLayout title="Active Alarms">
            <Head title="Active Alarms — Admin" />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Platform Alarm Queue</h1>
                        <p className="text-sm text-muted-foreground">
                            Monitor and triage critical vehicle alerts across all companies.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Select
                            value={filters.company_id ? String(filters.company_id) : 'all'}
                            onValueChange={(v) => updateFilter('company_id', v)}
                        >
                            <SelectTrigger className="w-48">
                                <SelectValue placeholder="All Companies" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All Companies</SelectItem>
                                {companies.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.alarm_type ?? 'all'}
                            onValueChange={(v) => updateFilter('alarm_type', v)}
                        >
                            <SelectTrigger className="w-44">
                                <SelectValue placeholder="All Types" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All Types</SelectItem>
                                {alarmTypes.map((type) => (
                                    <SelectItem key={type} value={type}>
                                        {getEventTypeLabel(type)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.status || 'open'}
                            onValueChange={(v) => updateFilter('status', v)}
                        >
                            <SelectTrigger className="w-36">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="open">Open</SelectItem>
                                <SelectItem value="acknowledged">Acknowledged</SelectItem>
                                <SelectItem value="all">All</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <Card className="overflow-hidden py-0">
                    <CardHeader className="border-b py-4">
                        <CardTitle>Alarms ({alarms.total})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                        <th className="p-3 text-left">Company</th>
                                        <th className="p-3 text-left">Vehicle</th>
                                        <th className="p-3 text-left">Alert</th>
                                        <th className="p-3 text-left">Time</th>
                                        <th className="p-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {alarms.data.map((alarm) => (
                                        <tr key={alarm.id} className="hover:bg-muted/30">
                                            <td className="p-3 font-medium">
                                                <Link
                                                    href={`/admin/companies/${alarm.companyId}`}
                                                    className="hover:underline"
                                                >
                                                    {alarm.companyName}
                                                </Link>
                                            </td>
                                            <td className="p-3 font-medium">{alarm.vehicle}</td>
                                            <td className="p-3">
                                                <div className="flex items-center gap-2">
                                                    <Badge variant={alarm.severity === 'critical' ? 'destructive' : 'secondary'}>
                                                        {getEventTypeLabel(alarm.eventType)}
                                                    </Badge>
                                                </div>
                                                {alarm.description && (
                                                    <div className="mt-1 text-xs text-muted-foreground">
                                                        {alarm.description}
                                                    </div>
                                                )}
                                            </td>
                                            <td className="p-3 text-xs text-muted-foreground whitespace-nowrap">
                                                {alarm.logTime ? new Date(alarm.logTime).toLocaleString() : '—'}
                                            </td>
                                            <td className="p-3 text-right">
                                                {alarm.acknowledgedAt ? (
                                                    <span className="text-xs text-muted-foreground">Acknowledged</span>
                                                ) : (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            router.patch(
                                                                `/admin/alarms/${alarm.id}/acknowledge`,
                                                                {},
                                                                { preserveScroll: true },
                                                            )
                                                        }
                                                    >
                                                        Acknowledge
                                                    </Button>
                                                )}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            links={alarms.links}
                            from={alarms.from}
                            to={alarms.to}
                            total={alarms.total}
                        />
                    </CardContent>
                </Card>
            </div>
        </AdminLayout>
    );
}