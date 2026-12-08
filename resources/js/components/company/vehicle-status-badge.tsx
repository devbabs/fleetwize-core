import { Badge } from '@/components/ui/badge';

export type VehicleConnectivityStatus = 'moving' | 'online_idle' | 'idle' | 'offline';

const VALID_STATUSES = new Set<VehicleConnectivityStatus>([
    'moving',
    'online_idle',
    'idle',
    'offline',
]);

export const VEHICLE_STATUS_COLORS: Record<VehicleConnectivityStatus, string> = {
    moving: '#89c44b',
    online_idle: '#3b82f6',
    idle: '#f59e0b',
    offline: '#9ca3af',
};

export function resolveVehicleStatus(input: {
    reportedAt?: string | null;
    speed?: number | null;
    fallbackStatus?: string | null;
}): VehicleConnectivityStatus {
    if (!input.reportedAt) {
        return input.fallbackStatus && VALID_STATUSES.has(input.fallbackStatus as VehicleConnectivityStatus)
            ? (input.fallbackStatus as VehicleConnectivityStatus)
            : 'offline';
    }

    const diffMs = Date.now() - new Date(input.reportedAt).getTime();

    if (diffMs > 3_600_000) {
        return 'offline';
    }

    if (diffMs > 300_000) {
        return 'idle';
    }

    if ((input.speed ?? 0) > 5) {
        return 'moving';
    }

    return 'online_idle';
}

export function VehicleStatusBadge({ status }: { status: VehicleConnectivityStatus }) {
    switch (status) {
        case 'moving':
            return <Badge className="border-transparent bg-brand-green/15 text-brand-green">Moving</Badge>;
        case 'online_idle':
            return <Badge variant="secondary">Online - Idle</Badge>;
        case 'idle':
            return <Badge variant="secondary" className="bg-amber-500/15 text-amber-600">Idle</Badge>;
        case 'offline':
        default:
            return <Badge variant="outline">Offline</Badge>;
    }
}