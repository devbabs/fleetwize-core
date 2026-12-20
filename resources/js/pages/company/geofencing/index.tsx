import { Head, router, useForm } from '@inertiajs/react';
import type * as LeafletNamespace from 'leaflet';
import 'leaflet/dist/leaflet.css';
import 'leaflet-draw/dist/leaflet.draw.css';
import { ShieldAlert, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { FormEvent } from 'react';
import type {
    Circle as CircleT,
    CircleMarker as CircleMarkerT,
    MapContainer as MapContainerT,
    Polygon as PolygonT,
    Popup as PopupT,
    TileLayer as TileLayerT,
    useMap as useMapT,
} from 'react-leaflet';

import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import CompanyLayout from '@/layouts/company/company-layout';
import { cn } from '@/lib/utils';
import {usePermission} from '@/hooks/use-permission';

type RuleType = 'authorized' | 'restricted' | 'monitor';

type VehicleOption = { id: number; label: string };

type AssignedVehicle = {
    id: number;
    label: string;
    ruleType: RuleType | null;
};

type GeofenceRow = {
    id: number;
    name: string;
    shape: 'circle' | 'polygon';
    centerLatitude: number | null;
    centerLongitude: number | null;
    radiusMeters: number | null;
    polygon: [number, number][] | null;
    color: string | null;
    ruleType: RuleType;
    alertOnEnter: boolean;
    alertOnExit: boolean;
    alarmOnBreach: boolean;
    isActive: boolean;
    synced: boolean;
    vehicleIds: number[];
    vehicleRules: Record<string, string>;
    vehicles: AssignedVehicle[];
    notifyEmail: boolean;
    notificationEmails: string[];
};

type GeofenceEventRow = {
    id: number;
    vehicleId: number;
    vehicleLabel: string;
    geofenceId: number | null;
    geofenceName: string | null;
    alarmType: 'geofenceBreach' | 'geofenceEnter' | 'geofenceExit' | string;
    description: string | null;
    severity: number;
    isBreach: boolean;
    latitude: number | null;
    longitude: number | null;
    gpsTime: string | null;
    acknowledgedAt: string | null;
};

type DrawnShape = {
    shape: 'circle' | 'polygon';
    centerLatitude: number | null;
    centerLongitude: number | null;
    radiusMeters: number | null;
    polygon: [number, number][] | null;
};

const PRESET_COLORS = ['#2f6f4f', '#2563eb', '#d97706', '#dc2626', '#7c3aed', '#0891b2'];
const LAGOS_CENTER: [number, number] = [6.5244, 3.3792];

const RULE_META: Record<RuleType, { label: string; hint: string; badgeClass: string }> = {
    authorized: {
        label: 'Authorized Zone',
        hint: 'Breach alarm triggers if vehicle EXITS this boundary.',
        badgeClass: 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-300',
    },
    restricted: {
        label: 'Restricted Zone',
        hint: 'Breach alarm triggers if vehicle ENTERS this boundary.',
        badgeClass: 'bg-red-100 text-red-800 border-red-200 dark:bg-red-950/60 dark:text-red-300',
    },
    monitor: {
        label: 'Monitor Only',
        hint: 'Logs entry and exit alerts without triggering a breach alarm.',
        badgeClass: 'bg-slate-100 text-slate-700 border-slate-200 dark:bg-slate-800 dark:text-slate-300',
    },
};

type LeafletBag = {
    L: typeof LeafletNamespace;
    MapContainer: typeof MapContainerT;
    TileLayer: typeof TileLayerT;
    CircleMarker: typeof CircleMarkerT;
    Circle: typeof CircleT;
    Polygon: typeof PolygonT;
    Popup: typeof PopupT;
    useMap: typeof useMapT;
};

function DrawControl({ leaflet, onCreated }: { leaflet: LeafletBag; onCreated: (shape: DrawnShape) => void }) {
    const map = leaflet.useMap();

    useEffect(() => {
        const draw = leaflet.L as any;
        let drawnItems: any;
        let control: any;
        let handleCreated: ((e: any) => void) | null = null;

        try {
            drawnItems = new draw.FeatureGroup();
            map.addLayer(drawnItems);

            control = new draw.Control.Draw({
                position: 'topright',
                draw: {
                    circle: { shapeOptions: { color: '#2f6f4f' } },
                    polygon: { shapeOptions: { color: '#2f6f4f' }, allowIntersection: false },
                    polyline: false,
                    rectangle: false,
                    marker: false,
                    circlemarker: false,
                },
                edit: false,
            });
            map.addControl(control);

            handleCreated = (e: any) => {
                if (e.layerType === 'circle') {
                    const center = e.layer.getLatLng();
                    onCreated({
                        shape: 'circle',
                        centerLatitude: center.lat,
                        centerLongitude: center.lng,
                        radiusMeters: e.layer.getRadius(),
                        polygon: null,
                    });
                } else if (e.layerType === 'polygon') {
                    const points: [number, number][] = e.layer
                        .getLatLngs()[0]
                        .map((p: { lat: number; lng: number }) => [p.lat, p.lng]);
                    onCreated({ shape: 'polygon', centerLatitude: null, centerLongitude: null, radiusMeters: null, polygon: points });
                }
            };

            map.on(draw.Draw.Event.CREATED, handleCreated);
        } catch (error) {
            console.error('Failed to initialize the geofence draw toolbar.', error);
        }

        return () => {
            if (handleCreated) map.off(draw.Draw.Event.CREATED, handleCreated);
            if (control) map.removeControl(control);
            if (drawnItems) map.removeLayer(drawnItems);
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    return null;
}

function ColorSwatches({ value, onChange }: { value: string; onChange: (color: string) => void }) {
    return (
        <div className="flex gap-2">
            {PRESET_COLORS.map((color) => (
                <button
                    key={color}
                    type="button"
                    onClick={() => onChange(color)}
                    className={cn('size-6 rounded-full border-2', value === color ? 'border-foreground' : 'border-transparent')}
                    style={{ backgroundColor: color }}
                />
            ))}
        </div>
    );
}

function RuleSettingsFields({
    ruleType,
    alertOnEnter,
    alertOnExit,
    alarmOnBreach,
    isActive,
    onChange,
}: {
    ruleType: RuleType;
    alertOnEnter: boolean;
    alertOnExit: boolean;
    alarmOnBreach: boolean;
    isActive: boolean;
    onChange: (patch: Partial<{ rule_type: RuleType; alert_on_enter: boolean; alert_on_exit: boolean; alarm_on_breach: boolean; is_active: boolean }>) => void;
}) {
    return (
        <div className="space-y-3 rounded-md border bg-muted/20 p-3">
            <div className="grid gap-1.5">
                <Label>Zone Rule</Label>
                <select
                    value={ruleType}
                    onChange={(e) => onChange({ rule_type: e.target.value as RuleType })}
                    className="rounded-md border bg-background px-3 py-2 text-sm"
                >
                    <option value="authorized">Authorized Zone — Breach on Exit</option>
                    <option value="restricted">Restricted / No-Go Zone — Breach on Entry</option>
                    <option value="monitor">Monitor Only — Entry &amp; Exit Alerts</option>
                </select>
                <p className="text-xs text-muted-foreground">{RULE_META[ruleType].hint}</p>
            </div>

            <div className="grid grid-cols-2 gap-2 pt-1 text-sm">
                <label className="flex items-center gap-2">
                    <Checkbox checked={alertOnEnter} onCheckedChange={(v) => onChange({ alert_on_enter: Boolean(v) })} />
                    Alert on Entry
                </label>
                <label className="flex items-center gap-2">
                    <Checkbox checked={alertOnExit} onCheckedChange={(v) => onChange({ alert_on_exit: Boolean(v) })} />
                    Alert on Exit
                </label>
                <label className="flex items-center gap-2">
                    <Checkbox
                        checked={alarmOnBreach}
                        disabled={ruleType === 'monitor'}
                        onCheckedChange={(v) => onChange({ alarm_on_breach: Boolean(v) })}
                    />
                    <span className={ruleType === 'monitor' ? 'text-muted-foreground' : ''}>Alarm on Breach</span>
                </label>
                <label className="flex items-center gap-2">
                    <Checkbox checked={isActive} onCheckedChange={(v) => onChange({ is_active: Boolean(v) })} />
                    Active
                </label>
            </div>
        </div>
    );
}

function parseNotificationEmails(raw: string): string[] {
    return Array.from(
        new Set(
            raw
                .split(/[\s,;]+/)
                .map((email) => email.trim().toLowerCase())
                .filter(Boolean),
        ),
    );
}

function GeofenceEmailSettings({
    enabled,
    emailsInput,
    onToggle,
    onEmailsChange,
    errors,
    idPrefix,
}: {
    enabled: boolean;
    emailsInput: string;
    onToggle: (next: boolean) => void;
    onEmailsChange: (value: string) => void;
    errors: Record<string, string | undefined>;
    idPrefix: string;
}) {
    const emailError = Object.entries(errors).find(([key]) =>
        key.startsWith('notification_emails'),
    )?.[1];

    return (
        <div className="space-y-3 rounded-lg border border-border p-3">
            <label
                htmlFor={`${idPrefix}_notify_email`}
                className="flex cursor-pointer items-start gap-3 select-none"
            >
                <Checkbox
                    id={`${idPrefix}_notify_email`}
                    checked={enabled}
                    onCheckedChange={(checked) => onToggle(checked === true)}
                    className="mt-0.5"
                />
                <div className="space-y-0.5">
                    <span className="text-sm font-medium text-foreground">
                        Email notification on breach
                    </span>
                    <p className="text-xs text-muted-foreground">
                        Send an email alert when an assigned vehicle breaches this zone.
                    </p>
                </div>
            </label>

            {enabled ? (
                <div className="grid gap-1.5 pl-7">
                    <Label
                        htmlFor={`${idPrefix}_notification_emails`}
                        className="text-xs text-muted-foreground"
                    >
                        Recipient emails (optional, comma-separated)
                    </Label>
                    <Input
                        id={`${idPrefix}_notification_emails`}
                        value={emailsInput}
                        onChange={(e) => onEmailsChange(e.target.value)}
                        placeholder="ops@company.com, security@company.com"
                    />
                    <p className="text-[11px] text-muted-foreground">
                        Leave blank to notify Company Admins &amp; Fleet Managers.
                    </p>
                    {emailError ? (
                        <p className="text-xs text-destructive">{emailError}</p>
                    ) : null}
                </div>
            ) : null}
        </div>
    );
}

function VehicleChecklist({
    vehicleOptions,
    selected,
    vehicleRules,
    onToggle,
    onRuleChange,
}: {
    vehicleOptions: VehicleOption[];
    selected: number[];
    vehicleRules: Record<string, string>;
    onToggle: (id: number) => void;
    onRuleChange: (id: number, rule: string) => void;
}) {
    return (
        <div className="max-h-48 space-y-2 overflow-y-auto rounded-md border p-3">
            {vehicleOptions.length === 0 ? (
                <p className="text-xs text-muted-foreground">No vehicles yet.</p>
            ) : (
                vehicleOptions.map((vehicle) => {
                    const isChecked = selected.includes(vehicle.id);
                    return (
                        <div key={vehicle.id} className="flex items-center justify-between gap-2 text-sm">
                            <label className="flex items-center gap-2">
                                <Checkbox checked={isChecked} onCheckedChange={() => onToggle(vehicle.id)} />
                                <span>{vehicle.label}</span>
                            </label>
                            {isChecked ? (
                                <select
                                    value={vehicleRules[String(vehicle.id)] ?? ''}
                                    onChange={(e) => onRuleChange(vehicle.id, e.target.value)}
                                    className="rounded border bg-background px-2 py-1 text-xs"
                                >
                                    <option value="">Default zone rule</option>
                                    <option value="authorized">Authorized (Exit = Breach)</option>
                                    <option value="restricted">Restricted (Entry = Breach)</option>
                                    <option value="monitor">Monitor Only</option>
                                </select>
                            ) : null}
                        </div>
                    );
                })
            )}
        </div>
    );
}

function CreateGeofenceDialog({
    shape,
    vehicleOptions,
    onOpenChange,
}: {
    shape: DrawnShape | null;
    vehicleOptions: VehicleOption[];
    onOpenChange: (open: boolean) => void;
}) {
    const { data, setData, post, processing, errors, reset, transform } = useForm({
        name: '',
        shape: 'circle' as 'circle' | 'polygon',
        color: PRESET_COLORS[0],
        center_latitude: null as number | null,
        center_longitude: null as number | null,
        radius_meters: null as number | null,
        polygon: null as [number, number][] | null,
        rule_type: 'authorized' as 'authorized' | 'restricted' | 'monitor',
        alert_on_enter: true,
        alert_on_exit: true,
        alarm_on_breach: true,
        notify_email: false,                   // <-- ADD
        notification_emails: [] as string[],   // <-- ADD
        is_active: true,
        vehicle_ids: [] as number[],
        vehicle_rules: {} as Record<string, string>,
    });

    const [emailsInput, setEmailsInput] = useState(''); // <-- ADD right below useForm

    useEffect(() => {
        if (shape) {
            setData((prev) => ({
                ...prev,
                shape: shape.shape,
                center_latitude: shape.centerLatitude,
                center_longitude: shape.centerLongitude,
                radius_meters: shape.radiusMeters,
                polygon: shape.polygon,
            }));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [shape]);

    const toggleVehicle = (id: number) => {
        setData('vehicle_ids', data.vehicle_ids.includes(id) ? data.vehicle_ids.filter((v) => v !== id) : [...data.vehicle_ids, id]);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        transform((formData) => ({
            ...formData,
            notification_emails: formData.notify_email ? parseNotificationEmails(emailsInput) : [],
        }));
        post('/geofences', {
            onSuccess: () => {
                reset();
                setEmailsInput('');
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={!!shape} onOpenChange={(open) => !open && onOpenChange(false)}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>New geofence</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="geofence_name">Name</Label>
                        <Input id="geofence_name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoFocus />
                        {errors.name ? <p className="text-xs text-destructive">{errors.name}</p> : null}
                    </div>

                    <RuleSettingsFields
                        ruleType={data.rule_type}
                        alertOnEnter={data.alert_on_enter}
                        alertOnExit={data.alert_on_exit}
                        alarmOnBreach={data.alarm_on_breach}
                        isActive={data.is_active}
                        onChange={(patch) => setData((prev) => ({ ...prev, ...patch }))}
                    />

                    <GeofenceEmailSettings
                        idPrefix="create_geofence"
                        enabled={data.notify_email}
                        emailsInput={emailsInput}
                        onToggle={(checked) => setData('notify_email', checked)}
                        onEmailsChange={setEmailsInput}
                        errors={errors}
                    />

                    <div className="grid gap-2">
                        <Label>Color</Label>
                        <ColorSwatches value={data.color} onChange={(color) => setData('color', color)} />
                    </div>

                    <div className="grid gap-2">
                        <Label>Assign to vehicles (optional per-vehicle rule override)</Label>
                        <VehicleChecklist
                            vehicleOptions={vehicleOptions}
                            selected={data.vehicle_ids}
                            vehicleRules={data.vehicle_rules}
                            onToggle={toggleVehicle}
                            onRuleChange={(id, rule) => setData('vehicle_rules', { ...data.vehicle_rules, [String(id)]: rule })}
                        />
                    </div>

                    <DialogFooter>
                        <Button
                            type="submit"
                            loading={processing}
                            className="bg-brand-navy text-white hover:bg-brand-navy/90 dark:bg-brand-green dark:text-brand-navy"
                        >
                            Save geofence
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function EditGeofenceDialog({
    geofence,
    vehicleOptions,
    onOpenChange,
}: {
    geofence: GeofenceRow | null;
    vehicleOptions: VehicleOption[];
    onOpenChange: (open: boolean) => void;
}) {
    const { data, setData, patch, processing, errors, reset, setDefaults, transform } = useForm({
        name: geofence?.name ?? '',
        shape: geofence?.shape ?? ('circle' as 'circle' | 'polygon'),
        color: geofence?.color ?? PRESET_COLORS[0],
        center_latitude: geofence?.centerLatitude ?? null,
        center_longitude: geofence?.centerLongitude ?? null,
        radius_meters: geofence?.radiusMeters ?? null,
        polygon: geofence?.polygon ?? null,
        rule_type: geofence?.ruleType ?? 'authorized',
        alert_on_enter: geofence?.alertOnEnter ?? true,
        alert_on_exit: geofence?.alertOnExit ?? true,
        alarm_on_breach: geofence?.alarmOnBreach ?? true,
        notify_email: geofence?.notifyEmail ?? false,                               // <-- ADD
        notification_emails: geofence?.notificationEmails ?? ([] as string[]),       // <-- ADD
        is_active: geofence?.isActive ?? true,
        vehicle_ids: geofence?.vehicleIds ?? ([] as number[]),
        vehicle_rules: geofence?.vehicleRules ?? ({} as Record<string, string>),
    });

    const [emailsInput, setEmailsInput] = useState(
        (geofence?.notificationEmails ?? []).join(', '),
    ); // <-- ADD right below useForm

    useEffect(() => {
        if (geofence) {
            const values = {
                name: geofence.name,
                shape: geofence.shape,
                color: geofence.color ?? PRESET_COLORS[0],
                rule_type: geofence.ruleType,
                alert_on_enter: geofence.alertOnEnter,
                alert_on_exit: geofence.alertOnExit,
                alarm_on_breach: geofence.alarmOnBreach,
                notify_email: Boolean(geofence.notifyEmail),
                notification_emails: geofence.notificationEmails ?? [],
                is_active: geofence.isActive,
                center_latitude: geofence.centerLatitude,
                center_longitude: geofence.centerLongitude,
                radius_meters: geofence.radiusMeters,
                polygon: geofence.polygon,
                vehicle_ids: geofence.vehicleIds,
                vehicle_rules: geofence.vehicleRules ?? {},
            };
            setDefaults(values);
            setData(values);
            setEmailsInput((geofence.notificationEmails ?? []).join(', '));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [geofence]);

    const toggleVehicle = (id: number) => {
        setData('vehicle_ids', data.vehicle_ids.includes(id) ? data.vehicle_ids.filter((v) => v !== id) : [...data.vehicle_ids, id]);
    };

    const submit = (e: FormEvent) => {
        e.preventDefault();
        if (!geofence) return;

        transform((formData) => ({
            ...formData,
            notification_emails: formData.notify_email ? parseNotificationEmails(emailsInput) : [],
        }));
        patch(`/geofences/${geofence.id}`, {
            onSuccess: () => {
                reset();
                setEmailsInput('');
                onOpenChange(false);
            },
        });
    };

    return (
        <Dialog open={!!geofence} onOpenChange={(open) => !open && onOpenChange(false)}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit geofence</DialogTitle>
                </DialogHeader>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-2">
                        <Label htmlFor="edit_geofence_name">Name</Label>
                        <Input id="edit_geofence_name" value={data.name} onChange={(e) => setData('name', e.target.value)} />
                        {errors.name ? <p className="text-xs text-destructive">{errors.name}</p> : null}
                    </div>

                    <RuleSettingsFields
                        ruleType={data.rule_type}
                        alertOnEnter={data.alert_on_enter}
                        alertOnExit={data.alert_on_exit}
                        alarmOnBreach={data.alarm_on_breach}
                        isActive={data.is_active}
                        onChange={(patch) => setData((prev) => ({ ...prev, ...patch }))}
                    />

                    <GeofenceEmailSettings
                        idPrefix="edit_geofence"
                        enabled={data.notify_email}
                        emailsInput={emailsInput}
                        onToggle={(checked) => setData('notify_email', checked)}
                        onEmailsChange={setEmailsInput}
                        errors={errors}
                    />

                    <div className="grid gap-2">
                        <Label>Color</Label>
                        <ColorSwatches value={data.color} onChange={(color) => setData('color', color)} />
                    </div>

                    <div className="grid gap-2">
                        <Label>Assign to vehicles</Label>
                        <VehicleChecklist
                            vehicleOptions={vehicleOptions}
                            selected={data.vehicle_ids}
                            vehicleRules={data.vehicle_rules}
                            onToggle={toggleVehicle}
                            onRuleChange={(id, rule) => setData('vehicle_rules', { ...data.vehicle_rules, [String(id)]: rule })}
                        />
                    </div>

                    <p className="text-xs text-muted-foreground">To change the shape itself, delete this geofence and draw a new one.</p>

                    <DialogFooter>
                        <Button
                            type="submit"
                            loading={processing}
                            className="bg-brand-navy text-white hover:bg-brand-navy/90 dark:bg-brand-green dark:text-brand-navy"
                        >
                            Save changes
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

type ReferenceVehicle = { id: number; label: string; latitude: number; longitude: number };

let leafletBagPromise: Promise<LeafletBag> | null = null;

function loadLeafletBag(): Promise<LeafletBag> {
    leafletBagPromise ??= (async () => {
        const leafletModule = await import('leaflet');
        (window as unknown as { L: typeof leafletModule }).L = leafletModule;
        await import('leaflet-draw');
        const reactLeafletModule = await import('react-leaflet');

        return {
            L: leafletModule,
            MapContainer: reactLeafletModule.MapContainer,
            TileLayer: reactLeafletModule.TileLayer,
            CircleMarker: reactLeafletModule.CircleMarker,
            Circle: reactLeafletModule.Circle,
            Polygon: reactLeafletModule.Polygon,
            Popup: reactLeafletModule.Popup,
            useMap: reactLeafletModule.useMap,
        };
    })();

    return leafletBagPromise;
}

export default function GeofencingIndex({
    geofences,
    recentEvents = [],
    vehicleOptions,
}: {
    geofences: GeofenceRow[];
    recentEvents?: GeofenceEventRow[];
    vehicleOptions: VehicleOption[];
}) {
    const [leaflet, setLeaflet] = useState<LeafletBag | null>(null);
    const [drawnShape, setDrawnShape] = useState<DrawnShape | null>(null);
    const [editing, setEditing] = useState<GeofenceRow | null>(null);
    const [deleting, setDeleting] = useState<GeofenceRow | null>(null);
    const [deleteInFlight, setDeleteInFlight] = useState(false);
    const [selectedVehicleFilter, setSelectedVehicleFilter] = useState<string>('');
    const [acknowledgingId, setAcknowledgingId] = useState<number | null>(null);
    const [referenceVehicles, setReferenceVehicles] = useState<ReferenceVehicle[]>([]);
    const { can } = usePermission();

    useEffect(() => {
        let cancelled = false;
        loadLeafletBag().then((bag) => {
            if (!cancelled) setLeaflet(bag);
        });
        return () => {
            cancelled = true;
        };
    }, []);

    useEffect(() => {
        fetch('/live-tracking/positions')
            .then((res) => res.json())
            .then(
                (json: {
                    vehicles: { id: number; name: string | null; licensePlate: string | null; latitude: number | null; longitude: number | null }[];
                }) => {
                    setReferenceVehicles(
                        json.vehicles
                            .filter((v) => v.latitude !== null && v.longitude !== null)
                            .map((v) => ({
                                id: v.id,
                                label: v.licensePlate ?? v.name ?? `Vehicle #${v.id}`,
                                latitude: v.latitude as number,
                                longitude: v.longitude as number,
                            })),
                    );
                },
            )
            .catch(() => {});
    }, []);

    const filteredGeofences = selectedVehicleFilter
        ? geofences.filter((g) => g.vehicleIds.includes(Number(selectedVehicleFilter)))
        : geofences;

    const filteredEvents = selectedVehicleFilter
        ? recentEvents.filter((e) => e.vehicleId === Number(selectedVehicleFilter))
        : recentEvents;

    const activeBreachesCount = filteredEvents.filter((e) => e.isBreach && !e.acknowledgedAt).length;

    const center: [number, number] = referenceVehicles.length > 0 ? [referenceVehicles[0].latitude, referenceVehicles[0].longitude] : LAGOS_CENTER;

    const confirmDelete = () => {
        if (!deleting) return;
        setDeleteInFlight(true);
        router.delete(`/geofences/${deleting.id}`, {
            onFinish: () => {
                setDeleteInFlight(false);
                setDeleting(null);
            },
        });
    };

    const acknowledgeEvent = (eventId: number) => {
        setAcknowledgingId(eventId);
        router.patch(
            `/alarms/${eventId}/clear`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setAcknowledgingId(null),
            },
        );
    };

    return (
        <CompanyLayout title="Geofencing">
            <Head title="Geofencing" />

            <div className="space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        Draw a circle or polygon on the map, assign vehicles, and configure entry/exit alerts or breach alarms.
                    </p>
                    <div className="flex items-center gap-3">
                        <select
                            value={selectedVehicleFilter}
                            onChange={(e) => setSelectedVehicleFilter(e.target.value)}
                            className="rounded-md border bg-background px-3 py-1.5 text-sm"
                        >
                            <option value="">All vehicles</option>
                            {vehicleOptions.map((v) => (
                                <option key={v.id} value={String(v.id)}>
                                    {v.label}
                                </option>
                            ))}
                        </select>
                        <span className="text-xs text-muted-foreground">{filteredGeofences.length} geofence(s)</span>
                    </div>
                </div>

                {activeBreachesCount > 0 ? (
                    <div className="flex items-center justify-between rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950/50 dark:text-red-200">
                        <div className="flex items-center gap-2 font-medium">
                            <ShieldAlert className="size-4" />
                            <span>
                                {activeBreachesCount} unacknowledged geofence breach alarm{activeBreachesCount === 1 ? '' : 's'}
                            </span>
                        </div>
                        <a href="#geofence-events" className="text-xs font-semibold underline underline-offset-4">
                            Review breaches
                        </a>
                    </div>
                ) : null}

                <Card className="h-[460px] overflow-hidden p-0">
                    {leaflet ? (
                        <leaflet.MapContainer center={center} zoom={12} scrollWheelZoom className="h-full w-full">
                            <leaflet.TileLayer
                                attribution='&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
                                url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                            />
                            <DrawControl leaflet={leaflet} onCreated={setDrawnShape} />

                            {referenceVehicles.map((vehicle) => (
                                <leaflet.CircleMarker
                                    key={vehicle.id}
                                    center={[vehicle.latitude, vehicle.longitude]}
                                    radius={5}
                                    pathOptions={{ color: '#ffffff', weight: 1, fillColor: '#2563eb', fillOpacity: 1 }}
                                >
                                    <leaflet.Popup>{vehicle.label}</leaflet.Popup>
                                </leaflet.CircleMarker>
                            ))}

                            {filteredGeofences.map((geofence) =>
                                geofence.shape === 'circle' && geofence.centerLatitude !== null && geofence.centerLongitude !== null ? (
                                    <leaflet.Circle
                                        key={geofence.id}
                                        center={[geofence.centerLatitude, geofence.centerLongitude]}
                                        radius={geofence.radiusMeters ?? 0}
                                        pathOptions={{
                                            color: geofence.color ?? PRESET_COLORS[0],
                                            fillOpacity: geofence.isActive ? 0.15 : 0.05,
                                            dashArray: geofence.isActive ? undefined : '6 6',
                                        }}
                                        eventHandlers={{ click: () => can('geofences.update') && setEditing(geofence) }}
                                    >
                                        <leaflet.Popup>
                                            {geofence.name} ({RULE_META[geofence.ruleType].label})
                                        </leaflet.Popup>
                                    </leaflet.Circle>
                                ) : geofence.polygon ? (
                                    <leaflet.Polygon
                                        key={geofence.id}
                                        positions={geofence.polygon}
                                        pathOptions={{
                                            color: geofence.color ?? PRESET_COLORS[0],
                                            fillOpacity: geofence.isActive ? 0.15 : 0.05,
                                            dashArray: geofence.isActive ? undefined : '6 6',
                                        }}
                                        eventHandlers={{ click: () => can('geofences.update') && setEditing(geofence) }}
                                    >
                                        <leaflet.Popup>
                                            {geofence.name} ({RULE_META[geofence.ruleType].label})
                                        </leaflet.Popup>
                                    </leaflet.Polygon>
                                ) : null,
                            )}
                        </leaflet.MapContainer>
                    ) : (
                        <div className="flex h-full items-center justify-center text-sm text-muted-foreground">Loading map…</div>
                    )}
                </Card>

                <Card className="overflow-hidden py-0">
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-5 py-3 font-medium">Name</th>
                                    <th className="px-5 py-3 font-medium">Rule &amp; Alerts</th>
                                    <th className="px-5 py-3 font-medium">Vehicles</th>
                                    <th className="px-5 py-3 font-medium">Status</th>
                                    <th className="px-5 py-3 font-medium"></th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {filteredGeofences.map((geofence) => (
                                    <tr key={geofence.id} className="hover:bg-muted/40">
                                        <td className="px-5 py-3 font-medium text-foreground">
                                            <span
                                                className="mr-2 inline-block size-2 rounded-full align-middle"
                                                style={{ backgroundColor: geofence.color ?? PRESET_COLORS[0] }}
                                            />
                                            {geofence.name}
                                            <div className="text-xs font-normal text-muted-foreground capitalize">{geofence.shape}</div>
                                        </td>
                                        <td className="px-5 py-3">
                                            <span
                                                className={cn(
                                                    'inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-medium',
                                                    RULE_META[geofence.ruleType].badgeClass,
                                                )}
                                            >
                                                {RULE_META[geofence.ruleType].label}
                                            </span>
                                            <div className="mt-1 text-xs text-muted-foreground">
                                                {[
                                                    geofence.alertOnEnter ? 'Entry' : null,
                                                    geofence.alertOnExit ? 'Exit' : null,
                                                    geofence.ruleType !== 'monitor' && geofence.alarmOnBreach ? 'Breach Alarm' : null,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' • ') || 'Muted'}
                                            </div>
                                        </td>
                                        {/* 3rd <td>: Vehicles */}
                                        <td className="px-5 py-3 text-muted-foreground">
                                            {geofence.vehicles.length === 0
                                                ? '—'
                                                : geofence.vehicles
                                                      .map((v) => (v.ruleType ? `${v.label} (${v.ruleType})` : v.label))
                                                      .join(', ')}
                                        </td>

                                        {/* <-- REPLACE THIS 4th <td> (Status) --> */}
                                        <td className="px-5 py-3">
                                            <div className="flex flex-wrap gap-1.5">
                                                {geofence.synced ? (
                                                    <Badge className="border-transparent bg-brand-green/15 text-brand-green">Synced</Badge>
                                                ) : (
                                                    <Badge variant="outline">Pending</Badge>
                                                )}
                                                {!geofence.isActive ? <Badge variant="secondary">Paused</Badge> : null}
                                                {geofence.notifyEmail ? (
                                                    <Badge variant="outline" className="border-sky-500/30 text-sky-700 dark:text-sky-400">
                                                        Email On
                                                    </Badge>
                                                ) : null}
                                            </div>
                                        </td>

                                        {/* 5th <td>: Edit / Delete actions */}
                                        <td className="px-5 py-3 text-right">
                                            <div className="flex justify-end gap-2">
                                                {can('geofences.update') ? (
                                                    <Button size="sm" variant="outline" onClick={() => setEditing(geofence)}>
                                                        Edit
                                                    </Button>
                                                ) : null}
                                                {can('geofences.delete') ? (
                                                    <Button size="sm" variant="outline" onClick={() => setDeleting(geofence)}>
                                                        <Trash2 className="size-4 text-destructive" />
                                                    </Button>
                                                ) : null}
                                            </div>
                                        </td>
                                    </tr>
                                ))}

                                {filteredGeofences.length === 0 ? (
                                    <tr>
                                        <td colSpan={5} className="px-6 py-10 text-center text-muted-foreground">
                                            No geofences match this filter. Draw one on the map above to get started.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                </Card>

                <Card id="geofence-events" className="overflow-hidden py-0">
                    <div className="border-b px-5 py-3">
                        <h3 className="text-sm font-semibold text-foreground">Recent Geofence Alerts &amp; Breaches</h3>
                    </div>
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b bg-muted/40 text-left text-xs tracking-wide text-muted-foreground uppercase">
                                <tr>
                                    <th className="px-5 py-3 font-medium">Vehicle</th>
                                    <th className="px-5 py-3 font-medium">Type</th>
                                    <th className="px-5 py-3 font-medium">Details</th>
                                    <th className="px-5 py-3 font-medium">Time</th>
                                    <th className="px-5 py-3 text-right font-medium">Status</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-border">
                                {filteredEvents.map((ev) => (
                                    <tr key={ev.id} className={ev.isBreach && !ev.acknowledgedAt ? 'bg-red-50/50 dark:bg-red-950/20' : ''}>
                                        <td className="px-5 py-3 font-medium whitespace-nowrap">{ev.vehicleLabel}</td>
                                        <td className="px-5 py-3 whitespace-nowrap">
                                            {ev.alarmType === 'geofenceBreach' ? (
                                                <Badge variant="destructive">Geofence Breach</Badge>
                                            ) : ev.alarmType === 'geofenceExit' ? (
                                                <Badge variant="secondary">Geofence Exit</Badge>
                                            ) : (
                                                <Badge variant="outline">Geofence Enter</Badge>
                                            )}
                                        </td>
                                        <td className="px-5 py-3 text-muted-foreground">{ev.description ?? '—'}</td>
                                        <td className="px-5 py-3 text-xs whitespace-nowrap text-muted-foreground">
                                            {ev.gpsTime ? new Date(ev.gpsTime).toLocaleString() : '—'}
                                        </td>
                                        <td className="px-5 py-3 text-right whitespace-nowrap">
                                            {ev.acknowledgedAt ? (
                                                <span className="text-xs text-muted-foreground">Acknowledged</span>
                                            ) : can('alarms.acknowledge') ? (
                                                <Button
                                                    size="sm"
                                                    variant={ev.isBreach ? 'destructive' : 'outline'}
                                                    loading={acknowledgingId === ev.id}
                                                    onClick={() => acknowledgeEvent(ev.id)}
                                                >
                                                    Acknowledge
                                                </Button>
                                            ) : null}
                                        </td>
                                    </tr>
                                ))}

                                {filteredEvents.length === 0 ? (
                                    <tr>
                                        <td colSpan={5} className="px-6 py-8 text-center text-muted-foreground">
                                            No geofence entry, exit, or breach events recorded yet.
                                        </td>
                                    </tr>
                                ) : null}
                            </tbody>
                        </table>
                    </div>
                </Card>
            </div>

            {can('geofences.create') ? (
                <CreateGeofenceDialog
                    shape={drawnShape}
                    vehicleOptions={vehicleOptions}
                    onOpenChange={(open) => !open && setDrawnShape(null)}
                />
            ) : null}
            <EditGeofenceDialog geofence={editing} vehicleOptions={vehicleOptions} onOpenChange={(open) => !open && setEditing(null)} />

            <Dialog open={!!deleting} onOpenChange={(open) => !open && setDeleting(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Remove {deleting?.name}?</DialogTitle>
                    </DialogHeader>
                    <DialogFooter>
                        <Button variant="outline" onClick={() => setDeleting(null)}>
                            Cancel
                        </Button>
                        <Button variant="destructive" loading={deleteInFlight} onClick={confirmDelete}>
                            Remove
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </CompanyLayout>
    );
}