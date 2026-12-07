import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/admin/admin-layout';
import type { Paginated } from '@/types/pagination';

interface GlobalVehicleRow {
    id: number;
    companyId: number;
    companyName: string;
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
}

interface Props {
    vehicles: Paginated<GlobalVehicleRow>;
    companies: { id: number; name: string }[];
    filters: {
        search: string;
        company_id: string | null;
        status: string | null;
    };
}

export default function GlobalVehiclesIndex({ vehicles, companies, filters }: Props) {
    const [search, setSearch] = useState(filters.search ?? '');

    const applyFilters = (next: { search?: string; company_id?: string; status?: string }) => {
        const params: Record<string, string> = {};
        const s = next.search !== undefined ? next.search : search;
        const c = next.company_id !== undefined ? next.company_id : (filters.company_id ?? 'all');
        const st = next.status !== undefined ? next.status : (filters.status ?? 'all');

        if (s) params.search = s;
        if (c && c !== 'all') params.company_id = c;
        if (st && st !== 'all') params.status = st;

        router.get('/admin/vehicles', params, { preserveState: true, preserveScroll: true });
    };

    return (
        <AdminLayout title="All Vehicles">
            <Head title="All Vehicles — Admin" />

            <div className="space-y-6">
                <div>
                    <h1 className="text-2xl font-bold tracking-tight">Global Fleet Directory</h1>
                    <p className="text-sm text-muted-foreground">
                        Search and inspect vehicles, IMEIs, and live telemetry across all tenant companies.
                    </p>
                </div>

                {/* Filter Bar */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilters({ search });
                    }}
                    className="flex flex-wrap items-center gap-3"
                >
                    <Input
                        placeholder="Search plate, VIN, or IMEI..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-64"
                    />

                    <Select
                        value={filters.company_id ? String(filters.company_id) : 'all'}
                        onValueChange={(val) => applyFilters({ company_id: val })}
                    >
                        <SelectTrigger className="w-52">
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
                        value={filters.status ?? 'all'}
                        onValueChange={(val) => applyFilters({ status: val })}
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="All Statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Statuses</SelectItem>
                            <SelectItem value="moving">Moving</SelectItem>
                            <SelectItem value="online">Online</SelectItem>
                            <SelectItem value="offline">Offline</SelectItem>
                        </SelectContent>
                    </Select>

                    <Button type="submit" size="sm">
                        Filter
                    </Button>
                </form>

                <Card className="overflow-hidden py-0">
                    <CardHeader className="border-b py-4">
                        <CardTitle>Vehicles ({vehicles.total})</CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                        <th className="p-3 text-left">Company</th>
                                        <th className="p-3 text-left">Vehicle</th>
                                        <th className="p-3 text-left">Tracker IMEI</th>
                                        <th className="p-3 text-left">Connectivity</th>
                                        <th className="p-3 text-right">Speed</th>
                                        <th className="p-3 text-right">Action</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {vehicles.data.map((v) => (
                                        <tr key={v.id} className="hover:bg-muted/30">
                                            <td className="p-3 font-medium">
                                                <Link
                                                    href={`/admin/companies/${v.companyId}`}
                                                    className="hover:underline"
                                                >
                                                    {v.companyName}
                                                </Link>
                                            </td>
                                            <td className="p-3">
                                                <div className="font-medium">{v.licensePlate ?? '—'}</div>
                                                <div className="text-xs text-muted-foreground">
                                                    {[v.make, v.model].filter(Boolean).join(' ') || v.name}
                                                </div>
                                            </td>
                                            <td className="p-3 font-mono text-xs">{v.trackerImei ?? '—'}</td>
                                            <td className="p-3">
                                                <Badge variant={v.connectivity === 'Moving' ? 'default' : 'outline'}>
                                                    {v.connectivity}
                                                </Badge>
                                            </td>
                                            <td className="p-3 text-right tabular-nums">{v.speed.toFixed(0)} km/h</td>
                                            <td className="p-3 text-right">
                                                <Button asChild size="sm" variant="outline">
                                                    <Link href={`/admin/vehicles/${v.id}`}>Inspect</Link>
                                                </Button>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            links={vehicles.links}
                            from={vehicles.from}
                            to={vehicles.to}
                            total={vehicles.total}
                        />
                    </CardContent>
                </Card>
            </div>
        </AdminLayout>
    );
}