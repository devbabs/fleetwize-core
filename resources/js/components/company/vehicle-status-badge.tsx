import { Badge } from '@/components/ui/badge';

export type VehicleActivityStatus = 'moving' | 'idling' | 'parked' | 'offline';
export type TrackerConnectivityStatus = 'online' | 'offline';
export type VehicleLifecycleStatus = 'active' | 'maintenance' | 'retired';

const ONLINE_THRESHOLD_MS = 15 * 60 * 1000;

export const VEHICLE_ACTIVITY_COLORS: Record<VehicleActivityStatus, string> = {
    moving: '#89c44b',   // Green
    idling: '#f59e0b',   // Amber (Engine running, stationary)
    parked: '#3b82f6',   // Blue (Engine off, stationary)
    offline: '#9ca3af',  // Gray (Tracker disconnected)
};

export function resolveTrackerConnectivity(input: {
    reportedAt?: string | null;
    isOnline?: boolean | null;
}): TrackerConnectivityStatus {
    if (input.reportedAt) {
        const diffMs = Date.now() - new Date(input.reportedAt).getTime();
        return diffMs <= ONLINE_THRESHOLD_MS ? 'online' : 'offline';
    }

    return input.isOnline ? 'online' : 'offline';
}

export function resolveVehicleActivityStatus(input: {
    reportedAt?: string | null;
    speed?: number | null;
    ignitionOn?: boolean | null;
    isOnline?: boolean | null;
    fallbackStatus?: string | null;
}): VehicleActivityStatus {
    const connectivity = resolveTrackerConnectivity({
        reportedAt: input.reportedAt,
        isOnline: input.isOnline,
    });

    if (connectivity === 'offline') {
        return 'offline';
    }

    if ((input.speed ?? 0) > 5) {
        return 'moving';
    }

    if (input.ignitionOn === true) {
        return 'idling';
    }

    if (input.ignitionOn === false) {
        return 'parked';
    }

    // Fallback when ignition telemetry is omitted by a basic tracker
    if (input.fallbackStatus === 'idling' || input.fallbackStatus === 'parked' || input.fallbackStatus === 'moving') {
        return input.fallbackStatus;
    }

    return 'parked';
}

export function VehicleActivityBadge({ status }: { status: VehicleActivityStatus }) {
    switch (status) {
        case 'moving':
            return (
                <Badge className="border-transparent bg-brand-green/15 text-brand-green">
                    Moving
                </Badge>
            );
        case 'idling':
            return (
                <Badge variant="secondary" className="bg-amber-500/15 text-amber-700 dark:text-amber-400">
                    Idling
                </Badge>
            );
        case 'parked':
            return (
                <Badge variant="secondary" className="bg-blue-500/15 text-blue-700 dark:text-blue-400">
                    Parked
                </Badge>
            );
        case 'offline':
        default:
            return <Badge variant="outline">Offline</Badge>;
    }
}

export function TrackerConnectivityBadge({ status }: { status: TrackerConnectivityStatus }) {
    if (status === 'online') {
        return (
            <Badge variant="outline" className="gap-1.5 border-emerald-500/30 text-emerald-700 dark:text-emerald-400">
                <span className="size-1.5 rounded-full bg-emerald-500" />
                Tracker Online
            </Badge>
        );
    }

    return (
        <Badge variant="outline" className="gap-1.5 text-muted-foreground">
            <span className="size-1.5 rounded-full bg-zinc-400" />
            Tracker Offline
        </Badge>
    );
}

export function VehicleLifecycleBadge({ status }: { status: string | null | undefined }) {
    switch (status) {
        case 'maintenance':
            return (
                <Badge variant="secondary" className="bg-amber-500/15 text-amber-700 dark:text-amber-400">
                    Maintenance
                </Badge>
            );
        case 'retired':
            return (
                <Badge variant="outline" className="border-destructive/40 text-destructive">
                    Retired
                </Badge>
            );
        case 'active':
        default:
            return (
                <Badge variant="outline" className="border-brand-navy/20 text-foreground">
                    Active
                </Badge>
            );
    }
}