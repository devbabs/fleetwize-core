import { Head, Link } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import {
    MapContainer,
    TileLayer,
    Polyline,
    Marker,
    Popup,
    useMap,
    Circle,
    Polygon,
} from 'react-leaflet';
import L from 'leaflet';

import 'leaflet/dist/leaflet.css';
import 'leaflet/dist/leaflet.css';

import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

type GeofenceOverlay = {
    id: number;
    name: string;
    shape: 'circle' | 'polygon';
    centerLatitude: number | null;
    centerLongitude: number | null;
    radiusMeters: number | null;
    polygon: [number, number][] | null;
    color: string | null;
    ruleType?: string | null;
    isAssignedToVehicle?: boolean;
};

interface RoutePoint {
    id: number;
    lat: number;
    lng: number;
    speed: number | null;
    heading: number | null;
    fixTime: string;
    ignition: boolean | null;
    motion: boolean | null;
}

interface Props {
    vehicle: {
        id: number;
        name: string;
    };

    trip: {
        id: number;
        startTime: string;
        endTime: string;
    };

    routePoints: RoutePoint[];
    geofences?: GeofenceOverlay[];
}

interface Props {
    vehicle: {
        id: number;
        name: string;
    };

    trip: {
        id: number;
        startTime: string;
        endTime: string;
    };

    routePoints: RoutePoint[];
}

const startIcon = new L.Icon({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,

    iconSize: [25, 41],
    iconAnchor: [12, 41],
    popupAnchor: [1, -34],
    shadowSize: [41, 41],
});

const endIcon = new L.Icon({
    iconUrl: markerIcon,
    iconRetinaUrl: markerIcon2x,
    shadowUrl: markerShadow,

    iconSize: [25, 41],
    iconAnchor: [12, 41],
    popupAnchor: [1, -34],
    shadowSize: [41, 41],
});

const vehicleIcon = (heading: number | null) =>
    L.divIcon({
        className: 'vehicle-playback-marker',
        html: `
            <div
                style="
                    transform: rotate(${heading ?? 0}deg);
                    font-size: 28px;
                    line-height: 1;
                "
            >
                🚗
            </div>
        `,
        iconSize: [32, 32],
        iconAnchor: [16, 16],
    });

function FitBounds({
    positions,
}: {
    positions: [number, number][];
}) {
    const map = useMap();

    useEffect(() => {
        if (positions.length > 0) {
            map.fitBounds(positions, {
                padding: [50, 50],
            });
        }
    }, [map, positions]);

    return null;
}

export default function Playback({
    vehicle,
    trip,
    routePoints,
    geofences = [],
}: Props) {
    const [index, setIndex] = useState(0);
    const [playing, setPlaying] = useState(false);
    const [speed, setSpeed] = useState(1);
    const [showGeofences, setShowGeofences] = useState(true);

    const positions = useMemo(
        () =>
            routePoints.map((point) => [
                point.lat,
                point.lng,
            ]) as [number, number][],
        [routePoints]
    );

    const currentPoint = routePoints[index];

    useEffect(() => {
        if (!playing) {
            return;
        }

        const interval = setInterval(() => {
            setIndex((current) => {
                if (current >= routePoints.length - 1) {
                    setPlaying(false);

                    return current;
                }

                return current + 1;
            });
        }, 1000 / speed);

        return () => clearInterval(interval);
    }, [playing, speed, routePoints.length]);

    const startPoint = routePoints[0];
    const endPoint =
        routePoints[routePoints.length - 1];

    return (
        <>
            <Head title="Trip Playback" />

            <div className="space-y-4 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl font-bold">
                            Trip Playback
                        </h1>

                        <p className="text-muted-foreground">
                            {vehicle.name}
                        </p>
                    </div>

                    <Link
                        href={`/vehicles/${vehicle.id}`}
                        className="rounded border px-4 py-2"
                    >
                        Back
                    </Link>
                </div>

                <div className="grid gap-4 md:grid-cols-4">
                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Start
                        </p>

                        <p>
                            {new Date(
                                trip.startTime
                            ).toLocaleString()}
                        </p>
                    </div>

                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            End
                        </p>

                        <p>
                            {new Date(
                                trip.endTime
                            ).toLocaleString()}
                        </p>
                    </div>

                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Route Points
                        </p>

                        <p>{routePoints.length}</p>
                    </div>

                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Progress
                        </p>

                        <p>
                            {index + 1} /{' '}
                            {routePoints.length}
                        </p>
                    </div>
                </div>

                <div className="flex flex-wrap gap-3 rounded border p-4">
                    <button
                        onClick={() =>
                            setPlaying((p) => !p)
                        }
                        className="rounded border px-4 py-2"
                    >
                        {playing
                            ? 'Pause'
                            : 'Play'}
                    </button>

                    <button
                        onClick={() => {
                            setPlaying(false);
                            setIndex(0);
                        }}
                        className="rounded border px-4 py-2"
                    >
                        Reset
                    </button>

                    <select
                        value={speed}
                        onChange={(e) =>
                            setSpeed(
                                Number(
                                    e.target.value
                                )
                            )
                        }
                        className="rounded border px-3 py-2"
                    >
                        <option value={1}>1x</option>
                        <option value={2}>2x</option>
                        <option value={5}>5x</option>
                        <option value={10}>10x</option>
                        <option value={20}>20x</option>
                    </select>

                    <input
                        type="range"
                        min={0}
                        max={
                            routePoints.length - 1
                        }
                        value={index}
                        onChange={(e) =>
                            setIndex(
                                Number(
                                    e.target.value
                                )
                            )
                        }
                        className="flex-1"
                    />

                    {geofences.length > 0 ? (
                        <label className="flex cursor-pointer items-center gap-2 rounded border px-3 py-2 text-sm select-none">
                            <input
                                type="checkbox"
                                checked={showGeofences}
                                onChange={(e) => setShowGeofences(e.target.checked)}
                                className="rounded border-border"
                            />
                            <span>Geofences ({geofences.length})</span>
                        </label>
                    ) : null}
                </div>

                <div className="grid gap-4 md:grid-cols-4">
                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Speed
                        </p>

                        <p>
                            {currentPoint?.speed ??
                                0}{' '}
                            km/h
                        </p>
                    </div>

                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Heading
                        </p>

                        <p>
                            {currentPoint?.heading ??
                                0}
                            °
                        </p>
                    </div>

                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Ignition
                        </p>

                        <p>
                            {currentPoint?.ignition
                                ? 'ON'
                                : 'OFF'}
                        </p>
                    </div>

                    <div className="rounded border p-4">
                        <p className="text-xs text-muted-foreground">
                            Time
                        </p>

                        <p>
                            {currentPoint
                                ? new Date(
                                      currentPoint.fixTime
                                  ).toLocaleString()
                                : '-'}
                        </p>
                    </div>
                </div>

                <div className="overflow-hidden rounded border">
                    <MapContainer
                        style={{
                            height: '700px',
                            width: '100%',
                        }}
                        center={[
                            positions[0]?.[0] ??
                                6.5244,
                            positions[0]?.[1] ??
                                3.3792,
                        ]}
                        zoom={14}
                    >
                        <TileLayer
                            url="https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png"
                        />

                        {showGeofences &&
                            geofences.map((geofence) => {
                                const zoneColor = geofence.color ?? '#2f6f4f';
                                const pathOptions = {
                                    color: zoneColor,
                                    weight: geofence.isAssignedToVehicle ? 2.5 : 1.5,
                                    fillColor: zoneColor,
                                    fillOpacity: geofence.isAssignedToVehicle ? 0.18 : 0.08,
                                    dashArray: geofence.isAssignedToVehicle ? undefined : '6 6',
                                };

                                if (
                                    geofence.shape === 'circle' &&
                                    geofence.centerLatitude !== null &&
                                    geofence.centerLongitude !== null
                                ) {
                                    return (
                                        <Circle
                                            key={`gf-${geofence.id}`}
                                            center={[
                                                geofence.centerLatitude,
                                                geofence.centerLongitude,
                                            ]}
                                            radius={geofence.radiusMeters ?? 0}
                                            pathOptions={pathOptions}
                                        >
                                            <Popup>
                                                <div className="space-y-0.5 text-xs">
                                                    <p className="font-semibold">{geofence.name}</p>
                                                    {geofence.ruleType ? (
                                                        <p className="capitalize text-muted-foreground">
                                                            Rule: {geofence.ruleType}
                                                        </p>
                                                    ) : null}
                                                    <p className="text-muted-foreground">
                                                        {geofence.isAssignedToVehicle
                                                            ? 'Assigned to this vehicle'
                                                            : 'Company geofence'}
                                                    </p>
                                                </div>
                                            </Popup>
                                        </Circle>
                                    );
                                }

                                if (geofence.polygon && geofence.polygon.length >= 3) {
                                    return (
                                        <Polygon
                                            key={`gf-${geofence.id}`}
                                            positions={geofence.polygon}
                                            pathOptions={pathOptions}
                                        >
                                            <Popup>
                                                <div className="space-y-0.5 text-xs">
                                                    <p className="font-semibold">{geofence.name}</p>
                                                    {geofence.ruleType ? (
                                                        <p className="capitalize text-muted-foreground">
                                                            Rule: {geofence.ruleType}
                                                        </p>
                                                    ) : null}
                                                    <p className="text-muted-foreground">
                                                        {geofence.isAssignedToVehicle
                                                            ? 'Assigned to this vehicle'
                                                            : 'Company geofence'}
                                                    </p>
                                                </div>
                                            </Popup>
                                        </Polygon>
                                    );
                                }

                                return null;
                            })}

                        <FitBounds
                            positions={positions}
                        />

                        <Polyline
                            positions={positions}
                        />

                        {startPoint && (
                            <Marker
                                position={[
                                    startPoint.lat,
                                    startPoint.lng,
                                ]}
                                icon={startIcon}
                            >
                                <Popup>
                                    Trip Start
                                </Popup>
                            </Marker>
                        )}

                        {endPoint && (
                            <Marker
                                position={[
                                    endPoint.lat,
                                    endPoint.lng,
                                ]}
                                icon={endIcon}
                            >
                                <Popup>
                                    Trip End
                                </Popup>
                            </Marker>
                        )}

                        {currentPoint && (
                            <Marker
                                position={[
                                    currentPoint.lat,
                                    currentPoint.lng,
                                ]}
                                icon={vehicleIcon(currentPoint.heading)}
                            >
                                <Popup>
                                    Current Position
                                </Popup>
                            </Marker>
                        )}
                    </MapContainer>
                </div>
            </div>
        </>
    );
}