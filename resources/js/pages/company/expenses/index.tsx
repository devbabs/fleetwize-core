import { Head, router, useForm } from '@inertiajs/react';
import {
    Banknote,
    Gauge,
    Layers,
    Plus,
    Repeat,
    Trash2,
    Wrench,
} from 'lucide-react';
import { useState } from 'react';
import {
    Bar,
    BarChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';

import { Pagination } from '@/components/company/pagination';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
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

type ExpenseEntry = {
    id: number;
    vehicleId: number;
    vehicle: string;
    vehicleLabel: string | null;
    vendor: string | null;
    reportedBy: string | null;
    type: string;
    typeLabel: string;
    amount: number;
    date: string | null;
    isRecurring: boolean;
    recurringFrequency: string | null;
    recurringEndDate: string | null;
    notes: string | null;
};

type ExpenseTypeOption = {
    value: string;
    label: string;
};

type VehicleOption = {
    id: number;
    plate: string;
    label: string;
};

type VendorOption = {
    id: number;
    name: string;
};

type Summary = {
    operatingAmount: number;
    fuelSpend: number;
    combinedTco: number;
    allInCostPerKm: number | null;
    totalDistanceKm: number;
    entriesCount: number;
    recurringCount: number;
    monthlyRecurringEstimate: number;
};

type CategoryRow = {
    type: string;
    label: string;
    total: number;
    count: number;
};

type VehicleTcoRow = {
    id: number;
    plate: string;
    label: string;
    operatingSpend: number;
    fuelSpend: number;
    totalTco: number;
    distanceKm: number;
    costPerKm: number | null;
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

export default function ExpensesIndex({
    expenses,
    filters,
    expenseTypes,
    vehicles,
    vendors,
    summary,
    categoryBreakdown,
    vehicleCostRanking,
}: {
    expenses: Paginated<ExpenseEntry>;
    filters: { range: string; vehicleId: number | null; type: string | null };
    expenseTypes: ExpenseTypeOption[];
    vehicles: VehicleOption[];
    vendors: VendorOption[];
    summary: Summary;
    categoryBreakdown: CategoryRow[];
    vehicleCostRanking: VehicleTcoRow[];
}) {
    const [openLogDialog, setOpenLogDialog] = useState(false);

    const form = useForm({
        vehicle_id: vehicles[0] ? String(vehicles[0].id) : '',
        vendor_id: '',
        expense_type: expenseTypes[0]?.value ?? 'maintenance',
        amount: '',
        date: new Date().toISOString().slice(0, 10),
        is_recurring: false,
        recurring_frequency: 'monthly',
        recurring_end_date: '',
        notes: '',
    });

    const applyFilters = (nextRange: string, nextVehicleId: string, nextType: string) => {
        router.get(
            '/expenses',
            {
                range: nextRange,
                vehicle_id: nextVehicleId === 'all' ? undefined : nextVehicleId,
                type: nextType === 'all' ? undefined : nextType,
            },
            { preserveState: true, preserveScroll: true }
        );
    };

    const submitExpense = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/expenses', {
            preserveScroll: true,
            onSuccess: () => {
                setOpenLogDialog(false);
                form.reset('amount', 'notes', 'recurring_end_date');
                form.setData('is_recurring', false);
            },
        });
    };

    const deleteExpense = (id: number) => {
        if (!confirm('Remove this expense entry?')) {
            return;
        }
        router.delete(`/expenses/${id}`, { preserveScroll: true });
    };

    const { can } = usePermission();

    return (
        <CompanyLayout title="Expenses & Fleet TCO">
            <Head title="Expenses & Fleet TCO" />

            {/* Filter & Action Bar */}
            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-wrap items-center gap-2">
                    <Select
                        value={filters.range}
                        onValueChange={(val) =>
                            applyFilters(
                                val,
                                filters.vehicleId ? String(filters.vehicleId) : 'all',
                                filters.type ?? 'all'
                            )
                        }
                    >
                        <SelectTrigger className="w-[155px]">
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
                        onValueChange={(val) =>
                            applyFilters(filters.range, val, filters.type ?? 'all')
                        }
                    >
                        <SelectTrigger className="w-[205px]">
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

                    <Select
                        value={filters.type ?? 'all'}
                        onValueChange={(val) =>
                            applyFilters(
                                filters.range,
                                filters.vehicleId ? String(filters.vehicleId) : 'all',
                                val
                            )
                        }
                    >
                        <SelectTrigger className="w-[215px]">
                            <SelectValue placeholder="All Categories" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Expense Categories</SelectItem>
                            {expenseTypes.map((t) => (
                                <SelectItem key={t.value} value={t.value}>
                                    {t.label}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>

                {can('expenses.create') ? (
                    <Dialog open={openLogDialog} onOpenChange={setOpenLogDialog}>
                        <DialogTrigger asChild>
                            <Button className="gap-2">
                                <Plus className="size-4" />
                                Log Expense
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <form onSubmit={submitExpense} className="space-y-4">
                                <DialogHeader>
                                    <DialogTitle>Log Fleet Expense</DialogTitle>
                                    <DialogDescription>
                                        Record a non-fuel vehicle cost (maintenance, repairs, insurance, permits, or parts).
                                    </DialogDescription>
                                </DialogHeader>

                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="space-y-1.5 sm:col-span-2">
                                        <Label>Vehicle</Label>
                                        <Select
                                            value={form.data.vehicle_id}
                                            onValueChange={(v) => form.setData('vehicle_id', v)}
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
                                        <Label>Category</Label>
                                        <Select
                                            value={form.data.expense_type}
                                            onValueChange={(v) => form.setData('expense_type', v)}
                                        >
                                            <SelectTrigger>
                                                <SelectValue placeholder="Category" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {expenseTypes.map((t) => (
                                                    <SelectItem key={t.value} value={t.value}>
                                                        {t.label}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="exp-amount">Amount (₦)</Label>
                                        <Input
                                            id="exp-amount"
                                            type="number"
                                            step="0.01"
                                            placeholder="e.g. 45000"
                                            value={form.data.amount}
                                            onChange={(e) => form.setData('amount', e.target.value)}
                                            required
                                        />
                                        {form.errors.amount ? (
                                            <p className="text-xs text-destructive">{form.errors.amount}</p>
                                        ) : null}
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="exp-date">Expense Date</Label>
                                        <Input
                                            id="exp-date"
                                            type="date"
                                            value={form.data.date}
                                            onChange={(e) => form.setData('date', e.target.value)}
                                            required
                                        />
                                    </div>

                                    {vendors.length > 0 ? (
                                        <div className="space-y-1.5">
                                            <Label>Vendor / Workshop</Label>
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

                                    <div className="flex items-center gap-2 pt-2 sm:col-span-2">
                                        <Checkbox
                                            id="exp-recurring"
                                            checked={form.data.is_recurring}
                                            onCheckedChange={(checked) =>
                                                form.setData('is_recurring', Boolean(checked))
                                            }
                                        />
                                        <Label htmlFor="exp-recurring" className="cursor-pointer font-normal">
                                            Recurring commitment (e.g. monthly insurance, permit, or subscription)
                                        </Label>
                                    </div>

                                    {form.data.is_recurring ? (
                                        <>
                                            <div className="space-y-1.5">
                                                <Label>Frequency</Label>
                                                <Select
                                                    value={form.data.recurring_frequency}
                                                    onValueChange={(v) => form.setData('recurring_frequency', v)}
                                                >
                                                    <SelectTrigger>
                                                        <SelectValue />
                                                    </SelectTrigger>
                                                    <SelectContent>
                                                        <SelectItem value="daily">Daily</SelectItem>
                                                        <SelectItem value="weekly">Weekly</SelectItem>
                                                        <SelectItem value="monthly">Monthly</SelectItem>
                                                        <SelectItem value="yearly">Yearly</SelectItem>
                                                    </SelectContent>
                                                </Select>
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="exp-end-date">End Date (Optional)</Label>
                                                <Input
                                                    id="exp-end-date"
                                                    type="date"
                                                    value={form.data.recurring_end_date}
                                                    onChange={(e) =>
                                                        form.setData('recurring_end_date', e.target.value)
                                                    }
                                                />
                                            </div>
                                        </>
                                    ) : null}

                                    <div className="space-y-1.5 sm:col-span-2">
                                        <Label htmlFor="exp-notes">Notes / Receipt Details</Label>
                                        <Input
                                            id="exp-notes"
                                            placeholder="Invoice #, part replaced, or description"
                                            value={form.data.notes}
                                            onChange={(e) => form.setData('notes', e.target.value)}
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
                                        Save Expense
                                    </Button>
                                </DialogFooter>
                            </form>
                        </DialogContent>
                    </Dialog>
                ) : null}
            </div>

            {/* 4 TCO & Operating Expense KPI Cards */}
            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Operating Expenses</CardTitle>
                        <Wrench className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-brand-navy dark:text-white">
                            {formatCurrency(summary.operatingAmount)}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {summary.entriesCount} non-fuel expense(s)
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Total Fleet Cost (TCO)</CardTitle>
                        <Banknote className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-foreground">
                            {formatCurrency(summary.combinedTco)}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Includes {formatCurrency(summary.fuelSpend)} fuel spend
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">All-In Cost / km</CardTitle>
                        <Gauge className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-foreground">
                            {summary.allInCostPerKm !== null
                                ? `${formatCurrency(summary.allInCostPerKm)}/km`
                                : '—'}
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Across {summary.totalDistanceKm.toLocaleString()} km driven
                        </p>
                    </CardContent>
                </Card>

                <Card>
                    <CardHeader className="flex flex-row items-center justify-between pb-2">
                        <CardTitle className="text-sm text-muted-foreground">Recurring Run-Rate</CardTitle>
                        <Repeat className="size-4 text-muted-foreground" />
                    </CardHeader>
                    <CardContent>
                        <p className="text-2xl font-semibold text-foreground">
                            {formatCurrency(summary.monthlyRecurringEstimate)}
                            <span className="text-sm font-normal text-muted-foreground">/mo</span>
                        </p>
                        <p className="mt-1 text-xs text-muted-foreground">
                            {summary.recurringCount} active recurring schedule(s)
                        </p>
                    </CardContent>
                </Card>
            </div>

            {/* Category Breakdown Chart + Per-Vehicle TCO Ranking */}
            <div className="grid gap-4 lg:grid-cols-3">
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <Layers className="size-4 text-muted-foreground" />
                            Spend by Category
                        </CardTitle>
                        <CardDescription>
                            Non-fuel operating expenditure distribution
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="h-[270px]">
                        {categoryBreakdown.length > 0 ? (
                            <ResponsiveContainer width="100%" height="100%">
                                <BarChart data={categoryBreakdown} layout="vertical" margin={{ left: 12 }}>
                                    <CartesianGrid strokeDasharray="3 3" className="stroke-border" />
                                    <XAxis type="number" tick={{ fontSize: 11 }} />
                                    <YAxis
                                        type="category"
                                        dataKey="label"
                                        width={110}
                                        tick={{ fontSize: 11 }}
                                    />
                                    <Tooltip formatter={(value) => formatCurrency(Number(value ?? 0))} />
                                    <Bar dataKey="total" name="Spend (₦)" fill="#0f172a" radius={[0, 4, 4, 0]} />
                                </BarChart>
                            </ResponsiveContainer>
                        ) : (
                            <div className="flex h-full items-center justify-center text-center text-xs text-muted-foreground">
                                Log operating expenses to visualize category spend.
                            </div>
                        )}
                    </CardContent>
                </Card>

                <Card className="overflow-hidden py-0 lg:col-span-2">
                    <CardHeader className="border-b py-4">
                        <CardTitle className="text-base">Vehicle Total Cost of Ownership (TCO)</CardTitle>
                        <CardDescription>
                            Combined non-fuel expenses + fuel spend vs. distance traveled per vehicle
                        </CardDescription>
                    </CardHeader>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-6 py-3 font-medium">Vehicle</th>
                                    <th className="px-6 py-3 font-medium">Operating</th>
                                    <th className="px-6 py-3 font-medium">Fuel</th>
                                    <th className="px-6 py-3 font-medium">Total TCO</th>
                                    <th className="px-6 py-3 font-medium">Distance</th>
                                    <th className="px-6 py-3 font-medium">Cost/km</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {vehicleCostRanking.map((row) => (
                                    <tr key={row.id}>
                                        <td className="px-6 py-3">
                                            <p className="font-medium text-foreground">{row.plate}</p>
                                            <p className="text-xs text-muted-foreground">{row.label}</p>
                                        </td>
                                        <td className="px-6 py-3 text-muted-foreground">
                                            {formatCurrency(row.operatingSpend)}
                                        </td>
                                        <td className="px-6 py-3 text-muted-foreground">
                                            {formatCurrency(row.fuelSpend)}
                                        </td>
                                        <td className="px-6 py-3 font-medium text-foreground">
                                            {formatCurrency(row.totalTco)}
                                        </td>
                                        <td className="px-6 py-3 text-muted-foreground">
                                            {row.distanceKm.toLocaleString()} km
                                        </td>
                                        <td className="px-6 py-3 text-foreground">
                                            {row.costPerKm !== null ? `${formatCurrency(row.costPerKm)}/km` : '—'}
                                        </td>
                                    </tr>
                                ))}

                                {vehicleCostRanking.length === 0 ? (
                                    <tr>
                                        <td colSpan={6} className="px-6 py-8 text-center text-muted-foreground">
                                            No vehicle operating or fuel costs recorded in this period.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>

            {/* Paginated Operating Expenses Ledger */}
            <Card className="overflow-hidden py-0">
                <CardHeader className="border-b py-4">
                    <CardTitle className="text-base">Expense Transactions Ledger</CardTitle>
                </CardHeader>
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                            <tr>
                                <th className="px-6 py-3 font-medium">Date</th>
                                <th className="px-6 py-3 font-medium">Vehicle</th>
                                <th className="px-6 py-3 font-medium">Category</th>
                                <th className="px-6 py-3 font-medium">Amount</th>
                                <th className="px-6 py-3 font-medium">Recurring</th>
                                <th className="px-6 py-3 font-medium">Vendor / Notes</th>
                                <th className="px-6 py-3 text-right font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-border">
                            {expenses.data.map((expense) => (
                                <tr key={expense.id}>
                                    <td className="px-6 py-3 text-foreground">{formatDate(expense.date)}</td>
                                    <td className="px-6 py-3 text-muted-foreground">{expense.vehicle}</td>
                                    <td className="px-6 py-3 text-foreground">{expense.typeLabel}</td>
                                    <td className="px-6 py-3 font-medium text-foreground">
                                        {formatCurrency(expense.amount)}
                                    </td>
                                    <td className="px-6 py-3">
                                        {expense.isRecurring ? (
                                            <Badge variant="secondary" className="capitalize">
                                                {expense.recurringFrequency ?? 'Recurring'}
                                            </Badge>
                                        ) : (
                                            <span className="text-muted-foreground">—</span>
                                        )}
                                    </td>
                                    <td className="px-6 py-3 text-muted-foreground">
                                        {[expense.vendor, expense.notes].filter(Boolean).join(' · ') || '—'}
                                    </td>
                                    <td className="px-6 py-3 text-right">
                                        {can('expenses.delete') ? (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => deleteExpense(expense.id)}
                                                title="Delete expense"
                                            >
                                                <Trash2 className="size-4 text-muted-foreground hover:text-destructive" />
                                            </Button>
                                        ) : null}
                                    </td>
                                </tr>
                            ))}

                            {expenses.data.length === 0 ? (
                                <tr>
                                    <td colSpan={7} className="px-6 py-10 text-center text-muted-foreground">
                                        No expenses logged for this period. Click "Log Expense" to record one.
                                    </td>
                                </tr>
                            ) : null}
                        </tbody>
                    </table>
                </div>
                <Pagination links={expenses.links} from={expenses.from} to={expenses.to} total={expenses.total} />
            </Card>
        </CompanyLayout>
    );
}