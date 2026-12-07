import { Head, router } from '@inertiajs/react';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/admin/admin-layout';
import type { Paginated } from '@/types/pagination';

interface AuditRow {
    id: number;
    event: string;
    category: string | null;
    severity: string | null;
    description: string;
    companyName: string;
    actor: string;
    ipAddress: string | null;
    createdAt: string | null;
}

interface Props {
    logs: Paginated<AuditRow>;
    companies: { id: number; name: string }[];
    filters: {
        company_id: string | null;
        category: string | null;
    };
}

export default function PlatformAuditLogsIndex({ logs, companies, filters }: Props) {
    const updateFilter = (key: string, value: string) => {
        const params: Record<string, string> = {
            ...(filters.company_id ? { company_id: String(filters.company_id) } : {}),
            ...(filters.category ? { category: filters.category } : {}),
        };

        if (value === 'all') {
            delete params[key];
        } else {
            params[key] = value;
        }

        router.get('/admin/audit-logs', params, { preserveState: true, preserveScroll: true });
    };

    return (
        <AdminLayout title="Platform Audit Logs">
            <Head title="Audit Logs — Admin" />

            <div className="space-y-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Platform Audit Trail</h1>
                        <p className="text-sm text-muted-foreground">
                            Cross-tenant record of admin impersonations, company lifecycle actions, and critical vehicle commands.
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
                            value={filters.category ?? 'all'}
                            onValueChange={(v) => updateFilter('category', v)}
                        >
                            <SelectTrigger className="w-40">
                                <SelectValue placeholder="All Categories" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All Categories</SelectItem>
                                <SelectItem value="admin">Admin</SelectItem>
                                <SelectItem value="command">Commands</SelectItem>
                                <SelectItem value="report">Reports</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                <Card className="overflow-hidden py-0">
                    <CardHeader className="border-b py-4">
                        <CardTitle>Activity Events ({logs.total})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                        <th className="p-3 text-left">Event</th>
                                        <th className="p-3 text-left">Tenant</th>
                                        <th className="p-3 text-left">Description</th>
                                        <th className="p-3 text-left">Actor / IP</th>
                                        <th className="p-3 text-left">Timestamp</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {logs.data.map((log) => (
                                        <tr key={log.id} className="hover:bg-muted/30">
                                            <td className="p-3 whitespace-nowrap">
                                                <Badge variant={log.severity === 'critical' ? 'destructive' : 'outline'}>
                                                    {log.event}
                                                </Badge>
                                            </td>
                                            <td className="p-3 font-medium whitespace-nowrap">{log.companyName}</td>
                                            <td className="p-3">{log.description}</td>
                                            <td className="p-3 text-xs">
                                                <div>{log.actor}</div>
                                                <div className="text-muted-foreground">{log.ipAddress ?? '—'}</div>
                                            </td>
                                            <td className="p-3 text-xs text-muted-foreground whitespace-nowrap">
                                                {log.createdAt ? new Date(log.createdAt).toLocaleString() : '—'}
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            links={logs.links}
                            from={logs.from}
                            to={logs.to}
                            total={logs.total}
                        />
                    </CardContent>
                </Card>
            </div>
        </AdminLayout>
    );
}