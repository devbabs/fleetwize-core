import { Head, Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import 'leaflet/dist/leaflet.css';
import type {
    CircleMarker as CircleMarkerT,
    MapContainer as MapContainerT,
    Popup as PopupT,
    TileLayer as TileLayerT,
    useMap as useMapT,
} from 'react-leaflet';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import AdminLayout from '@/layouts/admin/admin-layout';
import { cn } from '@/lib/utils';

interface GlobalTrackedVehicle {
    id: number;
    companyId: number;
    companyName: string;
    name: string | null;
    licensePlate: string | null;
    latitude: number;
    longitude: number;
    speed: number;
    heading: number;
    ignitionOn: boolean;
    isOnline: boolean;
    isMoving: boolean;
    reportedAt: string | null;
}

type StatusFilter = 'all' | 'moving' | 'online_idle' | 'offline';

type LeafletComponents = {
    MapContainer: typeof MapContainerT;
    TileLayer: typeof TileLayerT;
    CircleMarker: typeof CircleMarkerT;
    Popup: typeof PopupT;
    useMap: typeof useMapT;
};

const LAGOS_CENTER: [number, number] = [6.5244, 3.3792];

function resolveStatus(v: GlobalTrackedVehicle): Exclude<StatusFilter, 'all'> {
    if (!v.isOnline) return 'offline';
    if (v.isMoving || v.speed > 5) return 'moving';
    return 'online_idle';
}

const statusColors: Record<Exclude<StatusFilter, 'all'>, string> = {
    moving: '#89c44b',
    online_idle: '#3b82f6',
    offline: '#9ca3af',
};

function FlyTo({ leaflet, position }: { leaflet: LeafletComponents; position: [number, number] | null }) {
    const map = leaflet.useMap();

    useEffect(() => {
        if (position) {
            map.flyTo(position, Math.max(map.getZoom(), 14));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [position?.[0], position?.[1]]);

    return null;
}

interface Props {
    vehicles: GlobalTrackedVehicle[];
    companies: { id: number; name: string }[];
    selectedCompanyId: string | null;
}

export default function AdminGlobalLiveMap({ vehicles, companies, selectedCompanyId }: Props) {
    const [statusFilter, setStatusFilter] = useState<StatusFilter>('all');
    const [search, setSearch] = useState('');
    const [selectedVehicleId, setSelectedVehicleId] = useState<number | null>(null);
    const [leaflet, setLeaflet] = useState<LeafletComponents | null>(null);

    useEffect(() => {
        let cancelled = false;
        import('react-leaflet').then((mod) => {
            if (!cancelled) {
                setLeaflet({
                    MapContainer: mod.MapContainer,
                    TileLayer: mod.TileLayer,
                    CircleMarker: mod.CircleMarker,
                    Popup: mod.Popup,
                    useMap: mod.useMap,
                });
            }
        });
        return () => {
            cancelled = true;
        };
    }, []);

    const filteredVehicles = useMemo(() => {
        const q = search.trim().toLowerCase();
        return vehicles.filter((v) => {
            if (statusFilter !== 'all' && resolveStatus(v) !== statusFilter) {
                return false;
            }
            if (!q) return true;
            return [v.licensePlate, v.name, v.companyName]
                .filter(Boolean)
                .some((field) => field!.toLowerCase().includes(q));
        });
    }, [vehicles, statusFilter, search]);

    const selectedVehicle = useMemo(
        () => filteredVehicles.find((v) => v.id === selectedVehicleId) ?? null,
        [filteredVehicles, selectedVehicleId],
    );

    const handleCompanyChange = (value: string) => {
        router.get(
            '/admin/live-map',
            value === 'all' ? {} : { company_id: value },
            { preserveState: true, preserveScroll: true },
        );
    };

    return (
        <AdminLayout title="Global Live Map">
            <Head title="Global Live Map — Admin" />

            <div className="space-y-4">
                {/* Top Controls */}
                <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div>
                        <h1 className="text-2xl font-bold tracking-tight">Global Fleet Map</h1>
                        <p className="text-sm text-muted-foreground">
                            Live GPS positions across all active tenants ({filteredVehicles.length} vehicles plotted).
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Select
                            value={selectedCompanyId ? String(selectedCompanyId) : 'all'}
                            onValueChange={handleCompanyChange}
                        >
                            <SelectTrigger className="w-52">
                                <SelectValue placeholder="All Companies" />
                            </SelectTrigger>
                            <SelectContent className="z-[9999]">
                                <SelectItem value="all">All Companies</SelectItem>
                                {companies.map((c) => (
                                    <SelectItem key={c.id} value={String(c.id)}>
                                        {c.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>

                        {(['all', 'moving', 'online_idle', 'offline'] as StatusFilter[]).map((opt) => {
                            const labels: Record<StatusFilter, string> = {
                                all: 'All',
                                moving: 'Moving',
                                online_idle: 'Online - Idle',
                                offline: 'Offline',
                            };
                            return (
                                <Button
                                    key={opt}
                                    size="sm"
                                    variant={statusFilter === opt ? 'default' : 'outline'}
                                    onClick={() => setStatusFilter(opt)}
                                >
                                    {labels[opt]}
                                </Button>
                            );
                        })}
                    </div>
                </div>

                {/* Split Sidebar + Map */}
                <div className="grid gap-4 lg:grid-cols-12">
                    <Card className="flex h-[640px] flex-col overflow-hidden p-0 lg:col-span-4">
                        <div className="border-b p-3">
                            <div className="relative">
                                <Search className="absolute top-2.5 left-2.5 size-4 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(e) => setSearch(e.target.value)}
                                    placeholder="Filter plate or company..."
                                    className="pl-8"
                                />
                            </div>
                        </div>

                        <div className="flex-1 divide-y overflow-y-auto">
                            {filteredVehicles.length === 0 ? (
                                <div className="p-8 text-center text-sm text-muted-foreground">
                                    No vehicles match current filters.
                                </div>
                            ) : (
                                filteredVehicles.map((v) => {
                                    const st = resolveStatus(v);
                                    const isSelected = v.id === selectedVehicleId;

                                    return (
                                        <button
                                            key={v.id}
                                            type="button"
                                            onClick={() => setSelectedVehicleId(v.id)}
                                            className={cn(
                                                'flex w-full items-start justify-between gap-2 p-3 text-left transition-colors hover:bg-muted/50',
                                                isSelected && 'bg-muted',
                                            )}
                                        >
                                            <div className="min-w-0">
                                                <div className="font-medium">
                                                    {v.licensePlate ?? v.name ?? `#${v.id}`}
                                                </div>
                                                <div className="truncate text-xs text-muted-foreground">
                                                    {v.companyName}
                                                </div>
                                            </div>
                                            <div className="text-right shrink-0">
                                                <Badge
                                                    variant={st === 'moving' ? 'default' : 'outline'}
                                                    className="text-[11px]"
                                                >
                                                    {st === 'moving'
                                                        ? `${v.speed.toFixed(0)} km/h`
                                                        : st === 'online_idle'
                                                          ? 'Online - Idle'
                                                          : 'Offline'}
                                                </Badge>
                                            </div>
                                        </button>
                                    );
                                })
                            )}
                        </div>
                    </Card>

                    <Card className="h-[640px] overflow-hidden p-0 lg:col-span-8">
                        {leaflet ? (
                            <leaflet.MapContainer
                                center={
                                    filteredVehicles[0]
                                        ? [filteredVehicles[0].latitude, filteredVehicles[0].longitude]
                                        : LAGOS_CENTER
                                }
                                zoom={11}
                                className="h-full w-full z-0"
                            >
                                <leaflet.TileLayer
                                    attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
                                    url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                                />

                                <FlyTo
                                    leaflet={leaflet}
                                    position={
                                        selectedVehicle
                                            ? [selectedVehicle.latitude, selectedVehicle.longitude]
                                            : null
                                    }
                                />

                                {filteredVehicles.map((v) => {
                                    const st = resolveStatus(v);
                                    return (
                                        <leaflet.CircleMarker
                                            key={v.id}
                                            center={[v.latitude, v.longitude]}
                                            radius={8}
                                            pathOptions={{
                                                color: '#0f172a',
                                                weight: 1.5,
                                                fillColor: statusColors[st],
                                                fillOpacity: 0.9,
                                            }}
                                            eventHandlers={{
                                                click: () => setSelectedVehicleId(v.id),
                                            }}
                                        >
                                            <leaflet.Popup>
                                                <div className="min-w-44 space-y-1.5 text-xs">
                                                    <div className="font-bold text-sm">
                                                        {v.licensePlate ?? v.name}
                                                    </div>
                                                    <div className="text-muted-foreground">{v.companyName}</div>
                                                    <div>Speed: {v.speed.toFixed(0)} km/h</div>
                                                    <div>Ignition: {v.ignitionOn ? 'ON' : 'OFF'}</div>
                                                    <div className="pt-1">
                                                        <Link
                                                            href={`/admin/vehicles/${v.id}`}
                                                            className="font-semibold text-primary underline"
                                                        >
                                                            Inspect Vehicle →
                                                        </Link>
                                                    </div>
                                                </div>
                                            </leaflet.Popup>
                                        </leaflet.CircleMarker>
                                    );
                                })}
                            </leaflet.MapContainer>
                        ) : (
                            <div className="flex h-full items-center justify-center text-sm text-muted-foreground">
                                Loading map...
                            </div>
                        )}
                    </Card>
                </div>
            </div>
        </AdminLayout>
    );
}