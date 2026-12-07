import { Head, Link, router, useForm } from '@inertiajs/react';
import { Cpu, Plus, Trash2, Upload, UserCheck } from 'lucide-react';
import { useState } from 'react';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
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
import AdminLayout from '@/layouts/admin/admin-layout';
import type { Paginated } from '@/types/pagination';

interface TrackerRow {
    id: number;
    imei: string;
    serialNumber: string | null;
    model: string;
    protocol: string | null;
    simNumber: string | null;
    simIccid: string | null;
    simProvider: string | null;
    firmwareVersion: string | null;
    status: string;
    companyId: number | null;
    companyName: string | null;
    agentId: number | null;
    vehicleId: number | null;
    vehiclePlate: string | null;
    notes: string | null;
    assignedAt: string | null;
}

interface Props {
    trackers: Paginated<TrackerRow>;
    summary: {
        total: number;
        inStock: number;
        assigned: number;
        installed: number;
        faulty: number;
    };
    companies: { id: number; name: string }[];
    agents: { id: number; name: string }[];
    filters: {
        search: string;
        status: string | null;
        company_id: string | null;
    };
}

const HARDWARE_MODELS = [
    'Teltonika FMC150',
    'Teltonika FMC130 + ALL-CAN300',
    'Teltonika FMB920',
    'VD40',
    'VO40S',
    'B50',
];

function statusBadge(status: string) {
    switch (status) {
        case 'installed':
            return <Badge className="bg-brand-green/15 text-brand-green border-transparent">Installed</Badge>;
        case 'assigned':
            return <Badge variant="secondary">Assigned</Badge>;
        case 'faulty':
            return <Badge variant="destructive">Faulty / RMA</Badge>;
        case 'retired':
            return <Badge variant="outline">Retired</Badge>;
        default:
            return <Badge variant="outline">In Stock</Badge>;
    }
}

export default function TrackerInventoryIndex({
    trackers,
    summary,
    companies,
    agents,
    filters,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [createOpen, setCreateOpen] = useState(false);
    const [importOpen, setImportOpen] = useState(false);
    const [assigningTracker, setAssigningTracker] = useState<TrackerRow | null>(null);

    const createForm = useForm({
        imei: '',
        serial_number: '',
        model: 'Teltonika FMC150',
        protocol: 'teltonika',
        sim_number: '',
        sim_iccid: '',
        sim_provider: 'MTN',
        firmware_version: '',
        company_id: '',
        agent_id: '',
        notes: '',
    });

    const importForm = useForm<{ file: File | null }>({
        file: null,
    });

    const assignForm = useForm({
        company_id: '',
        agent_id: '',
        notes: '',
    });

    const applyFilters = (next: { search?: string; status?: string; company_id?: string }) => {
        const params: Record<string, string> = {};
        const s = next.search !== undefined ? next.search : search;
        const st = next.status !== undefined ? next.status : (filters.status ?? 'all');
        const c = next.company_id !== undefined ? next.company_id : (filters.company_id ?? 'all');

        if (s) params.search = s;
        if (st && st !== 'all') params.status = st;
        if (c && c !== 'all') params.company_id = c;

        router.get('/admin/trackers', params, { preserveState: true, preserveScroll: true });
    };

    const openAssignModal = (tracker: TrackerRow) => {
        setAssigningTracker(tracker);
        assignForm.setData({
            company_id: tracker.companyId ? String(tracker.companyId) : '',
            agent_id: tracker.agentId ? String(tracker.agentId) : '',
            notes: tracker.notes ?? '',
        });
    };

    const submitCreate = (e: React.FormEvent) => {
        e.preventDefault();
        createForm.post('/admin/trackers', {
            preserveScroll: true,
            onSuccess: () => {
                setCreateOpen(false);
                createForm.reset();
            },
        });
    };

    const submitImport = (e: React.FormEvent) => {
        e.preventDefault();
        importForm.post('/admin/trackers/import', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                setImportOpen(false);
                importForm.reset();
            },
        });
    };

    const submitAssign = (e: React.FormEvent) => {
        e.preventDefault();
        if (!assigningTracker) return;

        assignForm.patch(`/admin/trackers/${assigningTracker.id}/assign`, {
            preserveScroll: true,
            onSuccess: () => setAssigningTracker(null),
        });
    };

    return (
        <AdminLayout title="Tracker Inventory">
            <Head title="Tracker Inventory — Admin" />

            <div className="space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Tracker Hardware Inventory</h1>
                        <p className="text-sm text-muted-foreground">
                            Register GPS/CAN hardware, manage bundled SIMs, and pre-assign units to companies or field agents.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button variant="outline" onClick={() => setImportOpen(true)}>
                            <Upload className="mr-1.5 size-4" />
                            Bulk CSV Import
                        </Button>
                        <Button
                            className="bg-brand-navy text-white hover:bg-brand-navy/90 dark:bg-brand-green dark:text-brand-navy"
                            onClick={() => setCreateOpen(true)}
                        >
                            <Plus className="mr-1.5 size-4" />
                            Register Tracker
                        </Button>
                    </div>
                </div>

                {/* KPI Strip */}
                <div className="grid grid-cols-2 gap-4 lg:grid-cols-5">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs uppercase text-muted-foreground">Total Units</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">{summary.total}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs uppercase text-muted-foreground">In Stock</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums">{summary.inStock}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs uppercase text-muted-foreground">Pre-Assigned</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums text-sky-600">{summary.assigned}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs uppercase text-muted-foreground">Installed</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums text-brand-green">{summary.installed}</div>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-xs uppercase text-muted-foreground">Faulty / RMA</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <div className="text-2xl font-bold tabular-nums text-destructive">{summary.faulty}</div>
                        </CardContent>
                    </Card>
                </div>

                {/* Filters */}
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilters({ search });
                    }}
                    className="flex flex-wrap items-center gap-3"
                >
                    <Input
                        placeholder="Search IMEI, SIM, serial, model..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-64"
                    />

                    <Select
                        value={filters.status ?? 'all'}
                        onValueChange={(v) => applyFilters({ status: v })}
                    >
                        <SelectTrigger className="w-40">
                            <SelectValue placeholder="All Statuses" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Statuses</SelectItem>
                            <SelectItem value="in_stock">In Stock</SelectItem>
                            <SelectItem value="assigned">Assigned</SelectItem>
                            <SelectItem value="installed">Installed</SelectItem>
                            <SelectItem value="faulty">Faulty / RMA</SelectItem>
                        </SelectContent>
                    </Select>

                    <Select
                        value={filters.company_id ? String(filters.company_id) : 'all'}
                        onValueChange={(v) => applyFilters({ company_id: v })}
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

                    <Button type="submit" size="sm">
                        Filter
                    </Button>
                </form>

                {/* Inventory Table */}
                <Card className="overflow-hidden py-0">
                    <CardHeader className="border-b py-4">
                        <CardTitle className="flex items-center gap-2">
                            <Cpu className="size-4" />
                            Hardware Registry ({trackers.total})
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead>
                                    <tr className="border-b bg-muted/30 text-xs uppercase text-muted-foreground">
                                        <th className="p-3 text-left">IMEI / Serial</th>
                                        <th className="p-3 text-left">Model / Firmware</th>
                                        <th className="p-3 text-left">Bundled SIM</th>
                                        <th className="p-3 text-left">Status</th>
                                        <th className="p-3 text-left">Assigned Tenant / Vehicle</th>
                                        <th className="p-3 text-right">Actions</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y">
                                    {trackers.data.length === 0 ? (
                                        <tr>
                                            <td colSpan={6} className="p-8 text-center text-muted-foreground">
                                                No trackers found. Click &quot;Register Tracker&quot; or import a CSV batch.
                                            </td>
                                        </tr>
                                    ) : (
                                        trackers.data.map((t) => (
                                            <tr key={t.id} className="hover:bg-muted/30">
                                                <td className="p-3">
                                                    <div className="font-mono font-semibold">{t.imei}</div>
                                                    {t.serialNumber && (
                                                        <div className="text-xs text-muted-foreground">
                                                            S/N: {t.serialNumber}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="p-3">
                                                    <div className="font-medium">{t.model}</div>
                                                    <div className="text-xs text-muted-foreground">
                                                        {t.firmwareVersion ? `FW ${t.firmwareVersion}` : t.protocol ?? '—'}
                                                    </div>
                                                </td>
                                                <td className="p-3 text-xs">
                                                    <div>{t.simNumber ?? 'No SIM'}</div>
                                                    {t.simProvider && (
                                                        <div className="text-muted-foreground">{t.simProvider}</div>
                                                    )}
                                                </td>
                                                <td className="p-3">{statusBadge(t.status)}</td>
                                                <td className="p-3 text-xs">
                                                    {t.companyName ? (
                                                        <Link
                                                            href={`/admin/companies/${t.companyId}`}
                                                            className="font-medium hover:underline"
                                                        >
                                                            {t.companyName}
                                                        </Link>
                                                    ) : (
                                                        <span className="text-muted-foreground">Unassigned</span>
                                                    )}
                                                    {t.vehiclePlate && (
                                                        <div className="mt-0.5 text-brand-green font-medium">
                                                            Vehicle: {t.vehiclePlate}
                                                        </div>
                                                    )}
                                                </td>
                                                <td className="p-3 text-right">
                                                    <div className="flex justify-end gap-2">
                                                        {t.status !== 'installed' && (
                                                            <Button
                                                                size="sm"
                                                                variant="outline"
                                                                onClick={() => openAssignModal(t)}
                                                            >
                                                                <UserCheck className="mr-1 size-3.5" />
                                                                Assign
                                                            </Button>
                                                        )}

                                                        {t.status !== 'installed' && t.status !== 'faulty' && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() =>
                                                                    router.patch(
                                                                        `/admin/trackers/${t.id}/status`,
                                                                        { status: 'faulty' },
                                                                        { preserveScroll: true },
                                                                    )
                                                                }
                                                            >
                                                                Mark Faulty
                                                            </Button>
                                                        )}

                                                        {t.status !== 'installed' && (
                                                            <Button
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => {
                                                                    if (confirm(`Delete tracker ${t.imei}?`)) {
                                                                        router.delete(`/admin/trackers/${t.id}`, {
                                                                            preserveScroll: true,
                                                                        });
                                                                    }
                                                                }}
                                                            >
                                                                <Trash2 className="size-4 text-destructive" />
                                                            </Button>
                                                        )}
                                                    </div>
                                                </td>
                                            </tr>
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>
                        <Pagination
                            links={trackers.links}
                            from={trackers.from}
                            to={trackers.to}
                            total={trackers.total}
                        />
                    </CardContent>
                </Card>
            </div>

            {/* Register Tracker Modal */}
            <Dialog open={createOpen} onOpenChange={setCreateOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Register Tracker Device</DialogTitle>
                        <DialogDescription>
                            Add a GPS/CAN unit to central inventory and optionally pre-assign it to a company.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitCreate} className="grid gap-4 py-2">
                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="imei">IMEI (15 digits) *</Label>
                                <Input
                                    id="imei"
                                    required
                                    value={createForm.data.imei}
                                    onChange={(e) => createForm.setData('imei', e.target.value)}
                                />
                                {createForm.errors.imei && (
                                    <p className="text-xs text-destructive">{createForm.errors.imei}</p>
                                )}
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="model">Hardware Model *</Label>
                                <Select
                                    value={createForm.data.model}
                                    onValueChange={(v) => createForm.setData('model', v)}
                                >
                                    <SelectTrigger id="model">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent className="z-[9999]">
                                        {HARDWARE_MODELS.map((m) => (
                                            <SelectItem key={m} value={m}>
                                                {m}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="sim_number">Bundled SIM Number</Label>
                                <Input
                                    id="sim_number"
                                    placeholder="+234..."
                                    value={createForm.data.sim_number}
                                    onChange={(e) => createForm.setData('sim_number', e.target.value)}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="sim_provider">Network Provider</Label>
                                <Input
                                    id="sim_provider"
                                    value={createForm.data.sim_provider}
                                    onChange={(e) => createForm.setData('sim_provider', e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div className="grid gap-1.5">
                                <Label htmlFor="serial_number">Serial Number</Label>
                                <Input
                                    id="serial_number"
                                    value={createForm.data.serial_number}
                                    onChange={(e) => createForm.setData('serial_number', e.target.value)}
                                />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="firmware_version">Firmware Version</Label>
                                <Input
                                    id="firmware_version"
                                    value={createForm.data.firmware_version}
                                    onChange={(e) => createForm.setData('firmware_version', e.target.value)}
                                />
                            </div>
                        </div>

                        <div className="grid gap-1.5">
                            <Label>Pre-Assign to Company (Optional)</Label>
                            <Select
                                value={createForm.data.company_id || 'none'}
                                onValueChange={(v) => createForm.setData('company_id', v === 'none' ? '' : v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Keep in Unassigned Stock" />
                                </SelectTrigger>
                                <SelectContent className="z-[9999]">
                                    <SelectItem value="none">Keep in Unassigned Stock</SelectItem>
                                    {companies.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setCreateOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={createForm.processing}>
                                Save Tracker
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Bulk CSV Import Modal */}
            <Dialog open={importOpen} onOpenChange={setImportOpen}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Bulk Import Trackers (CSV)</DialogTitle>
                        <DialogDescription>
                            Upload a CSV with headers:{' '}
                            <code className="text-xs">
                                imei,model,sim_number,sim_iccid,sim_provider,serial_number,firmware_version
                            </code>
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitImport} className="space-y-4 py-2">
                        <div className="grid gap-2">
                            <Label htmlFor="csv_file">CSV File</Label>
                            <Input
                                id="csv_file"
                                type="file"
                                accept=".csv,text/csv"
                                required
                                onChange={(e) => importForm.setData('file', e.target.files?.[0] ?? null)}
                            />
                            {importForm.errors.file && (
                                <p className="text-xs text-destructive">{importForm.errors.file}</p>
                            )}
                        </div>

                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setImportOpen(false)}>
                                Cancel
                            </Button>
                            <Button type="submit" disabled={importForm.processing}>
                                Import Batch
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* Assign / Reassign Modal */}
            <Dialog open={!!assigningTracker} onOpenChange={(open) => !open && setAssigningTracker(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Assign Tracker {assigningTracker?.imei}</DialogTitle>
                        <DialogDescription>
                            Allocate this hardware unit to a tenant company or field agent, or return it to stock.
                        </DialogDescription>
                    </DialogHeader>

                    <form onSubmit={submitAssign} className="space-y-4 py-2">
                        <div className="grid gap-1.5">
                            <Label>Target Company</Label>
                            <Select
                                value={assignForm.data.company_id || 'none'}
                                onValueChange={(v) => assignForm.setData('company_id', v === 'none' ? '' : v)}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Unassigned (In Stock)" />
                                </SelectTrigger>
                                <SelectContent className="z-[9999]">
                                    <SelectItem value="none">Unassigned (In Stock)</SelectItem>
                                    {companies.map((c) => (
                                        <SelectItem key={c.id} value={String(c.id)}>
                                            {c.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>

                        {agents.length > 0 && (
                            <div className="grid gap-1.5">
                                <Label>Field Installer / Agent (Optional)</Label>
                                <Select
                                    value={assignForm.data.agent_id || 'none'}
                                    onValueChange={(v) => assignForm.setData('agent_id', v === 'none' ? '' : v)}
                                >
                                    <SelectTrigger>
                                        <SelectValue placeholder="None" />
                                    </SelectTrigger>
                                    <SelectContent className="z-[9999]">
                                        <SelectItem value="none">None</SelectItem>
                                        {agents.map((a) => (
                                            <SelectItem key={a.id} value={String(a.id)}>
                                                {a.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}

                        <div className="grid gap-1.5">
                            <Label htmlFor="assign_notes">Dispatch / Installation Notes</Label>
                            <Input
                                id="assign_notes"
                                value={assignForm.data.notes}
                                onChange={(e) => assignForm.setData('notes', e.target.value)}
                            />
                        </div>

                        <DialogFooter>
                            <Button
                                type="button"
                                variant="outline"
                                onClick={() => setAssigningTracker(null)}
                            >
                                Cancel
                            </Button>
                            <Button type="submit" disabled={assignForm.processing}>
                                Save Assignment
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AdminLayout>
    );
}