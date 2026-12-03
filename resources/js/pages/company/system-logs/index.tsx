import { Head, router } from '@inertiajs/react';
import {
    Download,
    Eye,
    FilterX,
    Search,
    ShieldAlert,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import CompanyLayout from '@/layouts/company/company-layout';
import type { Paginated } from '@/types/pagination';

interface SystemLogItem {
    id: number;
    actorName: string;
    actorEmail: string | null;
    actorRole: string | null;
    category: string;
    event: string;
    severity: 'info' | 'warning' | 'critical' | string;
    subjectLabel: string | null;
    description: string | null;
    oldValues: Record<string, unknown> | null;
    newValues: Record<string, unknown> | null;
    metadata: Record<string, unknown> | null;
    ipAddress: string | null;
    userAgent: string | null;
    createdAt: string | null;
}

interface Filters {
    search: string;
    category: string;
    severity: string;
    user_id: string;
    date_from: string;
    date_to: string;
}

interface FilterOptions {
    categories: string[];
    severities: string[];
    actors: Array<{ id: number; name: string }>;
}

function formatEventLabel(event: string): string {
    return event
        .replace(/[._-]/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatFieldLabel(field: string): string {
    return field
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function formatDiffValue(value: unknown): string {
    if (value === null || value === undefined || value === '') {
        return '—';
    }
    if (typeof value === 'boolean') {
        return value ? 'Yes' : 'No';
    }
    if (Array.isArray(value)) {
        return value.length > 0 ? value.join(', ') : '[]';
    }
    if (typeof value === 'object') {
        return JSON.stringify(value);
    }
    return String(value);
}

function severityBadge(severity: string) {
    switch (severity) {
        case 'critical':
            return <Badge variant="destructive">Critical</Badge>;
        case 'warning':
            return (
                <Badge className="border-amber-500/30 bg-amber-500/15 text-amber-700 hover:bg-amber-500/20 dark:text-amber-300">
                    Warning
                </Badge>
            );
        default:
            return <Badge variant="secondary">Info</Badge>;
    }
}

export default function SystemLogsIndex({
    logs,
    filters,
    filterOptions,
}: {
    logs: Paginated<SystemLogItem>;
    filters: Filters;
    filterOptions: FilterOptions;
}) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [selectedLog, setSelectedLog] = useState<SystemLogItem | null>(null);
    const debounceRef = useRef<ReturnType<typeof setTimeout> | null>(null);

    const hasActiveFilters = Boolean(
        filters.search ||
            filters.category ||
            filters.severity ||
            filters.user_id ||
            filters.date_from ||
            filters.date_to,
    );

    const applyFilters = (next: Partial<Filters>) => {
        const merged: Filters = {
            search: next.search !== undefined ? next.search : filters.search,
            category:
                next.category !== undefined ? next.category : filters.category,
            severity:
                next.severity !== undefined ? next.severity : filters.severity,
            user_id:
                next.user_id !== undefined ? next.user_id : filters.user_id,
            date_from:
                next.date_from !== undefined
                    ? next.date_from
                    : filters.date_from,
            date_to:
                next.date_to !== undefined ? next.date_to : filters.date_to,
        };

        const params: Record<string, string> = {};
        Object.entries(merged).forEach(([k, v]) => {
            if (v && v.trim() !== '') {
                params[k] = v.trim();
            }
        });

        router.get('/system-logs', params, {
            preserveState: true,
            replace: true,
        });
    };

    const onSearchChange = (value: string) => {
        setSearch(value);
        if (debounceRef.current) {
            clearTimeout(debounceRef.current);
        }
        debounceRef.current = setTimeout(
            () => applyFilters({ search: value }),
            350,
        );
    };

    const resetFilters = () => {
        setSearch('');
        router.get('/system-logs', {}, { preserveState: true, replace: true });
    };

    const exportCsvUrl = useMemo(() => {
        const params = new URLSearchParams();
        Object.entries(filters).forEach(([k, v]) => {
            if (v && v.trim() !== '') {
                params.set(k, v.trim());
            }
        });
        const qs = params.toString();
        return `/system-logs/export${qs ? `?${qs}` : ''}`;
    }, [filters]);

    const diffKeys = useMemo(() => {
        if (!selectedLog) return [];
        const keys = new Set<string>([
            ...Object.keys(selectedLog.oldValues ?? {}),
            ...Object.keys(selectedLog.newValues ?? {}),
        ]);
        return Array.from(keys);
    }, [selectedLog]);

    return (
        <CompanyLayout title="System Audit Logs">
            <Head title="System Audit Logs" />

            <div className="space-y-4">
                {/* Header & Export */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">
                            System Audit Trail
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Immutable record of staff actions, role changes,
                            remote commands, and configuration updates.
                        </p>
                    </div>

                    <Button asChild variant="outline">
                        <a href={exportCsvUrl}>
                            <Download className="mr-2 size-4" />
                            Export Audit CSV
                        </a>
                    </Button>
                </div>

                {/* Filter Bar */}
                <Card className="p-4">
                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                        <div className="relative lg:col-span-2">
                            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                value={search}
                                onChange={(e) => onSearchChange(e.target.value)}
                                placeholder="Search action, target, actor, or IP…"
                                className="pl-9"
                            />
                        </div>

                        <Select
                            value={filters.category || 'all'}
                            onValueChange={(val) =>
                                applyFilters({
                                    category: val === 'all' ? '' : val,
                                })
                            }
                        >
                            <SelectTrigger className="w-full">
                                <SelectValue placeholder="All categories" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All categories
                                </SelectItem>
                                {(filterOptions.categories ?? []).map((cat) => (
                                    <SelectItem
                                        key={cat}
                                        value={cat}
                                        className="capitalize"
                                    >
                                        {cat}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.severity || 'all'}
                            onValueChange={(val) =>
                                applyFilters({
                                    severity: val === 'all' ? '' : val,
                                })
                            }
                        >
                            <SelectTrigger className="w-full">
                                <SelectValue placeholder="All severities" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All severities
                                </SelectItem>
                                {(filterOptions.severities ?? []).map((sev) => (
                                    <SelectItem
                                        key={sev}
                                        value={sev}
                                        className="capitalize"
                                    >
                                        {sev}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <Select
                            value={filters.user_id || 'all'}
                            onValueChange={(val) =>
                                applyFilters({
                                    user_id: val === 'all' ? '' : val,
                                })
                            }
                        >
                            <SelectTrigger className="w-full">
                                <SelectValue placeholder="All actors" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All actors</SelectItem>
                                {(filterOptions.actors ?? []).map((actor) => (
                                    <SelectItem
                                        key={actor.id}
                                        value={String(actor.id)}
                                    >
                                        {actor.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        <div className="flex items-center gap-2">
                            <Input
                                type="date"
                                value={filters.date_from ?? ''}
                                onChange={(e) =>
                                    applyFilters({ date_from: e.target.value })
                                }
                                title="From date"
                            />
                            <Input
                                type="date"
                                value={filters.date_to ?? ''}
                                onChange={(e) =>
                                    applyFilters({ date_to: e.target.value })
                                }
                                title="To date"
                            />
                        </div>
                    </div>

                    {hasActiveFilters ? (
                        <div className="mt-3 flex justify-end">
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                onClick={resetFilters}
                            >
                                <FilterX className="mr-1.5 size-3.5" />
                                Clear filters
                            </Button>
                        </div>
                    ) : null}
                </Card>

                {/* Audit Table */}
                <Card className="overflow-hidden py-0">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-4 py-3 font-medium">
                                        Timestamp
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Actor
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Category / Event
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Severity
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        Action &amp; Target
                                    </th>
                                    <th className="px-4 py-3 font-medium">
                                        IP Address
                                    </th>
                                    <th className="px-4 py-3 text-right font-medium">
                                        Inspect
                                    </th>
                                </tr>
                            </thead>

                            <tbody className="divide-y divide-border">
                                {logs.data.map((log) => {
                                    const hasDiff =
                                        (log.oldValues &&
                                            Object.keys(log.oldValues).length >
                                                0) ||
                                        (log.newValues &&
                                            Object.keys(log.newValues).length >
                                                0);

                                    return (
                                        <tr
                                            key={log.id}
                                            className="hover:bg-muted/20"
                                        >
                                            <td className="px-4 py-3 whitespace-nowrap text-xs text-muted-foreground">
                                                {log.createdAt
                                                    ? new Date(
                                                          log.createdAt,
                                                      ).toLocaleString()
                                                    : '—'}
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="font-medium text-foreground">
                                                    {log.actorName}
                                                </div>
                                                {log.actorRole ? (
                                                    <div className="text-xs capitalize text-muted-foreground">
                                                        {log.actorRole.replace(
                                                            /[-_]/g,
                                                            ' ',
                                                        )}
                                                    </div>
                                                ) : null}
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap">
                                                <div className="text-[11px] font-medium uppercase tracking-wide text-muted-foreground">
                                                    {log.category}
                                                </div>
                                                <Badge
                                                    variant="outline"
                                                    className="mt-0.5 font-mono text-xs"
                                                >
                                                    {formatEventLabel(
                                                        log.event,
                                                    )}
                                                </Badge>
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap">
                                                {severityBadge(log.severity)}
                                            </td>

                                            <td className="px-4 py-3">
                                                <div className="text-foreground">
                                                    {log.description ?? '—'}
                                                </div>
                                                <div className="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                                                    {log.subjectLabel ? (
                                                        <span>
                                                            Target:{' '}
                                                            <strong className="font-medium text-foreground">
                                                                {
                                                                    log.subjectLabel
                                                                }
                                                            </strong>
                                                        </span>
                                                    ) : null}
                                                    {hasDiff ? (
                                                        <span className="rounded bg-primary/10 px-1.5 py-0.5 text-[11px] font-medium text-primary">
                                                            Field diff recorded
                                                        </span>
                                                    ) : null}
                                                </div>
                                            </td>

                                            <td className="px-4 py-3 whitespace-nowrap font-mono text-xs text-muted-foreground">
                                                {log.ipAddress ?? '—'}
                                            </td>

                                            <td className="px-4 py-3 text-right whitespace-nowrap">
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        setSelectedLog(log)
                                                    }
                                                >
                                                    <Eye className="size-4" />
                                                </Button>
                                            </td>
                                        </tr>
                                    );
                                })}

                                {logs.data.length === 0 ? (
                                    <tr>
                                        <td
                                            colSpan={7}
                                            className="px-6 py-10 text-center text-muted-foreground"
                                        >
                                            No audit log entries match the
                                            selected filters.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>

                    <Pagination
                        links={logs.links}
                        from={logs.from}
                        to={logs.to}
                        total={logs.total}
                    />
                </Card>
            </div>

            {/* Audit Entry Detail & Diff Modal */}
            <Dialog
                open={!!selectedLog}
                onOpenChange={(open) => !open && setSelectedLog(null)}
            >
                <DialogContent className="max-h-[85vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <ShieldAlert className="size-4 text-primary" />
                            <span>
                                {selectedLog
                                    ? formatEventLabel(selectedLog.event)
                                    : 'Audit Entry'}
                            </span>
                        </DialogTitle>
                        <DialogDescription>
                            {selectedLog?.description}
                        </DialogDescription>
                    </DialogHeader>

                    {selectedLog ? (
                        <div className="space-y-4 text-sm">
                            <div className="grid grid-cols-2 gap-3 rounded-lg border bg-muted/30 p-3 text-xs">
                                <div>
                                    <span className="text-muted-foreground">
                                        Actor:
                                    </span>{' '}
                                    <strong className="text-foreground">
                                        {selectedLog.actorName}
                                    </strong>
                                    {selectedLog.actorEmail
                                        ? ` (${selectedLog.actorEmail})`
                                        : ''}
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        Role:
                                    </span>{' '}
                                    <strong className="capitalize text-foreground">
                                        {selectedLog.actorRole?.replace(
                                            /[-_]/g,
                                            ' ',
                                        ) ?? 'System'}
                                    </strong>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        IP Address:
                                    </span>{' '}
                                    <code className="text-foreground">
                                        {selectedLog.ipAddress ?? '—'}
                                    </code>
                                </div>
                                <div>
                                    <span className="text-muted-foreground">
                                        Timestamp:
                                    </span>{' '}
                                    <strong className="text-foreground">
                                        {selectedLog.createdAt
                                            ? new Date(
                                                  selectedLog.createdAt,
                                              ).toLocaleString()
                                            : '—'}
                                    </strong>
                                </div>
                                {selectedLog.subjectLabel ? (
                                    <div className="col-span-2">
                                        <span className="text-muted-foreground">
                                            Affected Record:
                                        </span>{' '}
                                        <strong className="text-foreground">
                                            {selectedLog.subjectLabel}
                                        </strong>
                                    </div>
                                ) : null}
                            </div>

                            {diffKeys.length > 0 ? (
                                <div>
                                    <h4 className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        Before / After Field Changes
                                    </h4>
                                    <div className="overflow-hidden rounded-lg border">
                                        <table className="w-full text-xs">
                                            <thead className="border-b bg-muted/40 text-left uppercase text-muted-foreground">
                                                <tr>
                                                    <th className="px-3 py-2">
                                                        Field
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        Before
                                                    </th>
                                                    <th className="px-3 py-2">
                                                        After
                                                    </th>
                                                </tr>
                                            </thead>
                                            <tbody className="divide-y">
                                                {diffKeys.map((key) => (
                                                    <tr key={key}>
                                                        <td className="px-3 py-2 font-medium">
                                                            {formatFieldLabel(
                                                                key,
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-rose-600 dark:text-rose-400">
                                                            {formatDiffValue(
                                                                selectedLog
                                                                    .oldValues?.[
                                                                    key
                                                                ],
                                                            )}
                                                        </td>
                                                        <td className="px-3 py-2 text-emerald-600 dark:text-emerald-400">
                                                            {formatDiffValue(
                                                                selectedLog
                                                                    .newValues?.[
                                                                    key
                                                                ],
                                                            )}
                                                        </td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            ) : null}

                            {selectedLog.metadata &&
                            Object.keys(selectedLog.metadata).length > 0 ? (
                                <div>
                                    <h4 className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-muted-foreground">
                                        Context Metadata
                                    </h4>
                                    <pre className="overflow-x-auto rounded-lg border bg-muted/30 p-3 text-xs">
                                        {JSON.stringify(
                                            selectedLog.metadata,
                                            null,
                                            2,
                                        )}
                                    </pre>
                                </div>
                            ) : null}

                            {selectedLog.userAgent ? (
                                <div className="text-[11px] text-muted-foreground">
                                    <strong>User-Agent:</strong>{' '}
                                    {selectedLog.userAgent}
                                </div>
                            ) : null}
                        </div>
                    ) : null}
                </DialogContent>
            </Dialog>
        </CompanyLayout>
    );
}