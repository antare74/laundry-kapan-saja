import React, { useEffect, useRef, useState } from 'react';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { Crosshair, ExternalLink, Loader2, MapPin, Navigation, Search } from 'lucide-react';

const OSM_TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
const OSM_ATTR = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

function toValidCoord(val, fallback) {
    const n = Number(val);
    return Number.isFinite(n) && val !== '' && val !== null && val !== undefined ? n : fallback;
}

function escapeHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

function makeBadgeIcon(label, bgHex, borderHex = '#ffffff', pulse = false) {
    return L.divIcon({
        className: 'bg-transparent border-0',
        html: `
            <div style="display:flex;flex-direction:column;align-items:center;transform:translate(-50%,-100%);pointer-events:auto;">
                <div style="background:${bgHex};color:#fff;border:2px solid ${borderHex};border-radius:9999px;padding:3px 9px;font-size:11px;font-weight:700;white-space:nowrap;box-shadow:0 4px 10px rgba(15,23,42,0.28);${pulse ? 'outline:4px solid rgba(37,99,235,0.22);' : ''}">
                    ${escapeHtml(label)}
                </div>
                <div style="width:0;height:0;border-left:5px solid transparent;border-right:5px solid transparent;border-top:7px solid ${bgHex};margin-top:-1px;"></div>
            </div>
        `,
        iconSize: [0, 0],
        iconAnchor: [0, 0],
    });
}

function haversineKm(lat1, lon1, lat2, lon2) {
    const R = 6371;
    const dLat = ((lat2 - lat1) * Math.PI) / 180;
    const dLon = ((lon2 - lon1) * Math.PI) / 180;
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos((lat1 * Math.PI) / 180) * Math.cos((lat2 * Math.PI) / 180) * Math.sin(dLon / 2) * Math.sin(dLon / 2);
    return R * (2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a)));
}

/**
 * Pemilih Pin Ala Gojek: Cari alamat (Nominatim OSM), geser pin / klik peta,
 * tombol Lokasi Saya, Reverse Geocode ke alamat, dan lingkaran radius opsional.
 */
export function GojekPinPicker({
    latitude,
    longitude,
    onChange,
    onAddressResolved,
    radiusMeters = 0,
    height = '260px',
    searchPlaceholder = 'Cari nama jalan, perumahan, atau gedung...',
    pinLabel = 'Titik Pin',
}) {
    const mapDivRef = useRef(null);
    const mapRef = useRef(null);
    const markerRef = useRef(null);
    const circleRef = useRef(null);
    const onChangeRef = useRef(onChange);
    onChangeRef.current = onChange;

    const [query, setQuery] = useState('');
    const [results, setResults] = useState([]);
    const [searching, setSearching] = useState(false);
    const [resolvingAddress, setResolvingAddress] = useState(false);

    const safeLat = toValidCoord(latitude, -6.2261);
    const safeLng = toValidCoord(longitude, 106.8583);

    useEffect(() => {
        if (!mapDivRef.current) return undefined;

        const map = L.map(mapDivRef.current, {
            center: [safeLat, safeLng],
            zoom: 15,
            zoomControl: true,
        });
        L.tileLayer(OSM_TILE_URL, { attribution: OSM_ATTR, maxZoom: 19 }).addTo(map);

        const marker = L.marker([safeLat, safeLng], {
            draggable: true,
            icon: makeBadgeIcon(pinLabel, '#dc2626', '#ffffff', true),
        }).addTo(map);

        const emitCoords = (lat, lng) => {
            onChangeRef.current?.({
                latitude: Number(lat.toFixed(6)),
                longitude: Number(lng.toFixed(6)),
            });
        };

        marker.on('dragend', () => {
            const pos = marker.getLatLng();
            emitCoords(pos.lat, pos.lng);
        });

        map.on('click', (ev) => {
            marker.setLatLng(ev.latlng);
            emitCoords(ev.latlng.lat, ev.latlng.lng);
        });

        mapRef.current = map;
        markerRef.current = marker;

        const t1 = setTimeout(() => map.invalidateSize(), 120);
        const t2 = setTimeout(() => map.invalidateSize(), 400);

        return () => {
            clearTimeout(t1);
            clearTimeout(t2);
            circleRef.current = null;
            markerRef.current = null;
            mapRef.current = null;
            map.remove();
        };
    }, []);

    useEffect(() => {
        const map = mapRef.current;
        const marker = markerRef.current;
        if (!map || !marker) return;

        const cur = marker.getLatLng();
        if (Math.abs(cur.lat - safeLat) > 0.00001 || Math.abs(cur.lng - safeLng) > 0.00001) {
            marker.setLatLng([safeLat, safeLng]);
            map.panTo([safeLat, safeLng], { animate: true });
        }

        if (Number(radiusMeters) > 0) {
            if (!circleRef.current) {
                circleRef.current = L.circle([safeLat, safeLng], {
                    radius: Number(radiusMeters),
                    color: '#2563EB',
                    weight: 2,
                    fillColor: '#3B82F6',
                    fillOpacity: 0.14,
                }).addTo(map);
            } else {
                circleRef.current.setLatLng([safeLat, safeLng]);
                circleRef.current.setRadius(Number(radiusMeters));
            }
        } else if (circleRef.current) {
            circleRef.current.remove();
            circleRef.current = null;
        }
    }, [safeLat, safeLng, radiusMeters]);

    const handleSearch = async () => {
        const q = query.trim();
        if (!q) return;
        setSearching(true);
        try {
            const res = await fetch(
                `https://nominatim.openstreetmap.org/search?format=json&countrycodes=id&limit=5&q=${encodeURIComponent(q)}`
            );
            const data = await res.json();
            setResults(Array.isArray(data) ? data : []);
        } catch {
            setResults([]);
        } finally {
            setSearching(false);
        }
    };

    const handlePickResult = (item) => {
        const lat = Number(Number(item.lat).toFixed(6));
        const lng = Number(Number(item.lon).toFixed(6));
        onChange?.({ latitude: lat, longitude: lng });
        if (onAddressResolved && item.display_name) {
            onAddressResolved(item.display_name);
        }
        mapRef.current?.setView([lat, lng], 16);
        setResults([]);
    };

    const handleLocateMe = () => {
        if (!navigator.geolocation) return;
        navigator.geolocation.getCurrentPosition((pos) => {
            const lat = Number(pos.coords.latitude.toFixed(6));
            const lng = Number(pos.coords.longitude.toFixed(6));
            onChange?.({ latitude: lat, longitude: lng });
            mapRef.current?.setView([lat, lng], 16);
        });
    };

    const handleResolveAddress = async () => {
        if (!onAddressResolved) return;
        setResolvingAddress(true);
        try {
            const res = await fetch(
                `https://nominatim.openstreetmap.org/reverse?format=json&lat=${safeLat}&lon=${safeLng}`
            );
            const data = await res.json();
            if (data?.display_name) {
                onAddressResolved(data.display_name);
            }
        } catch {
            // Abaikan error reverse-geocode jika offline
        } finally {
            setResolvingAddress(false);
        }
    };

    return (
        <div className="space-y-2">
            <div className="relative">
                <div className="flex flex-wrap gap-2">
                    <div className="relative flex-1 min-w-[200px]">
                        <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
                        <input
                            type="text"
                            placeholder={searchPlaceholder}
                            value={query}
                            onChange={(e) => setQuery(e.target.value)}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter') {
                                    e.preventDefault();
                                    handleSearch();
                                }
                            }}
                            className="w-full pl-9 pr-3 py-2 rounded-lg border border-slate-300 bg-white text-xs sm:text-sm outline-none focus:border-blue-500"
                        />
                    </div>
                    <button
                        type="button"
                        onClick={handleSearch}
                        disabled={searching}
                        className="px-3.5 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-semibold inline-flex items-center gap-1.5"
                    >
                        {searching ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <Search className="w-3.5 h-3.5" />}
                        <span>Cari</span>
                    </button>
                    <button
                        type="button"
                        onClick={handleLocateMe}
                        className="px-3 py-2 rounded-lg bg-white border border-slate-300 hover:bg-slate-50 text-slate-700 text-xs font-semibold inline-flex items-center gap-1"
                    >
                        <Crosshair className="w-3.5 h-3.5 text-blue-700" />
                        <span>Lokasi Saya</span>
                    </button>
                    {onAddressResolved && (
                        <button
                            type="button"
                            onClick={handleResolveAddress}
                            disabled={resolvingAddress}
                            className="px-3 py-2 rounded-lg bg-blue-50 hover:bg-blue-100 border border-blue-200 text-blue-700 text-xs font-semibold inline-flex items-center gap-1"
                        >
                            {resolvingAddress ? <Loader2 className="w-3.5 h-3.5 animate-spin" /> : <MapPin className="w-3.5 h-3.5" />}
                            <span>Isi Alamat dari Pin</span>
                        </button>
                    )}
                </div>

                {results.length > 0 && (
                    <div className="absolute z-20 mt-1 w-full max-h-48 overflow-y-auto rounded-xl border border-slate-300 bg-white shadow-lg divide-y divide-slate-100">
                        {results.map((item) => (
                            <button
                                key={item.place_id}
                                type="button"
                                onClick={() => handlePickResult(item)}
                                className="w-full px-3.5 py-2 text-left text-xs hover:bg-blue-50 transition"
                            >
                                <div className="font-semibold text-slate-900 line-clamp-1">{item.display_name}</div>
                            </button>
                        ))}
                    </div>
                )}
            </div>

            <div className="relative isolate z-0 rounded-xl overflow-hidden border border-slate-300 bg-slate-100" style={{ height }}>
                <div ref={mapDivRef} className="w-full h-full" />
                <div className="pointer-events-none absolute bottom-2 left-2 z-[400] bg-white/95 backdrop-blur px-2.5 py-1 rounded-md border border-slate-200 text-[11px] font-medium text-slate-700 shadow-xs">
                    Klik peta atau geser pin merah ({safeLat.toFixed(5)}, {safeLng.toFixed(5)})
                    {Number(radiusMeters) > 0 ? ` • Radius ${radiusMeters}m` : ''}
                </div>
            </div>
        </div>
    );
}

/**
 * Peta Kurir Multi-Pin + Garis Rute Jalan OSRM + Estimasi Jarak & ETA ala Gojek.
 */
export function CourierRouteMap({ branch, deliveries = [], selectedDeliveryId, onSelectDelivery, height = '310px' }) {
    const mapDivRef = useRef(null);
    const mapRef = useRef(null);
    const layerGroupRef = useRef(null);
    const routeLayerRef = useRef(null);
    const onSelectRef = useRef(onSelectDelivery);
    onSelectRef.current = onSelectDelivery;

    const [routeInfo, setRouteInfo] = useState(null);
    const [loadingRoute, setLoadingRoute] = useState(false);

    const bLat = toValidCoord(branch?.latitude, -6.2261);
    const bLng = toValidCoord(branch?.longitude, 106.8583);

    const mappedDeliveries = deliveries.filter(
        (d) =>
            d.latitude !== null &&
            d.latitude !== undefined &&
            d.latitude !== '' &&
            d.longitude !== null &&
            d.longitude !== undefined &&
            d.longitude !== '' &&
            Number.isFinite(Number(d.latitude)) &&
            Number.isFinite(Number(d.longitude))
    );

    const selectedDelivery =
        mappedDeliveries.find((d) => Number(d.id) === Number(selectedDeliveryId)) ||
        mappedDeliveries.find((d) => d.status !== 'completed') ||
        mappedDeliveries[0] ||
        null;

    useEffect(() => {
        if (!mapDivRef.current) return undefined;

        const map = L.map(mapDivRef.current, {
            center: [bLat, bLng],
            zoom: 14,
            zoomControl: true,
        });
        L.tileLayer(OSM_TILE_URL, { attribution: OSM_ATTR, maxZoom: 19 }).addTo(map);
        layerGroupRef.current = L.layerGroup().addTo(map);
        routeLayerRef.current = L.layerGroup().addTo(map);
        mapRef.current = map;

        const t1 = setTimeout(() => map.invalidateSize(), 120);
        const t2 = setTimeout(() => map.invalidateSize(), 420);

        return () => {
            clearTimeout(t1);
            clearTimeout(t2);
            layerGroupRef.current = null;
            routeLayerRef.current = null;
            mapRef.current = null;
            map.remove();
        };
    }, []);

    // Render Pin Toko + Semua Pin Delivery
    useEffect(() => {
        const map = mapRef.current;
        const group = layerGroupRef.current;
        if (!map || !group) return;

        group.clearLayers();
        const points = [[bLat, bLng]];

        L.marker([bLat, bLng], {
            icon: makeBadgeIcon(`Toko (${branch?.code || 'Utama'})`, '#059669'),
        }).addTo(group);

        mappedDeliveries.forEach((d) => {
            const dLat = Number(d.latitude);
            const dLng = Number(d.longitude);
            const isSelected = selectedDelivery && Number(d.id) === Number(selectedDelivery.id);
            const bg = d.status === 'completed' ? '#64748b' : d.direction === 'pickup' ? '#d97706' : '#2563eb';
            const prefix = d.direction === 'pickup' ? 'Jemput' : 'Antar';
            const marker = L.marker([dLat, dLng], {
                icon: makeBadgeIcon(`${prefix}: ${String(d.customer_name || '').split(' ')[0]}`, bg, '#ffffff', isSelected),
            }).addTo(group);
            marker.on('click', () => onSelectRef.current?.(d.id));
            points.push([dLat, dLng]);
        });

        if (!selectedDelivery) {
            if (points.length > 1) {
                map.fitBounds(L.latLngBounds(points), { padding: [40, 40], maxZoom: 15 });
            } else {
                map.setView([bLat, bLng], 15);
            }
        }
    }, [bLat, bLng, branch?.code, deliveries, selectedDelivery?.id]);

    // Fetch & Render Garis Rute OSRM antara Cabang dan Tugas Terpilih
    useEffect(() => {
        const map = mapRef.current;
        const routeGroup = routeLayerRef.current;
        if (!map || !routeGroup) return undefined;

        routeGroup.clearLayers();
        if (!selectedDelivery) {
            setRouteInfo(null);
            return undefined;
        }

        const dLat = Number(selectedDelivery.latitude);
        const dLng = Number(selectedDelivery.longitude);
        const controller = new AbortController();
        setLoadingRoute(true);

        const drawFallback = () => {
            const line = L.polyline(
                [
                    [bLat, bLng],
                    [dLat, dLng],
                ],
                { color: '#2563EB', weight: 4, dashArray: '8 6', opacity: 0.85 }
            ).addTo(routeGroup);
            map.fitBounds(line.getBounds(), { padding: [55, 55], maxZoom: 16 });
            const km = Math.max(0.2, haversineKm(bLat, bLng, dLat, dLng));
            setRouteInfo({
                distanceKm: km.toFixed(1),
                durationMin: Math.max(2, Math.round(km * 3.5)),
                isFallback: true,
            });
        };

        fetch(
            `https://router.project-osrm.org/route/v1/driving/${bLng},${bLat};${dLng},${dLat}?overview=full&geometries=geojson`,
            { signal: controller.signal }
        )
            .then((r) => (r.ok ? r.json() : Promise.reject(new Error('OSRM unavailable'))))
            .then((json) => {
                const route = json?.routes?.[0];
                const coords = route?.geometry?.coordinates;
                if (!coords?.length) {
                    drawFallback();
                    return;
                }
                const latLngs = coords.map(([lng, lat]) => [lat, lng]);
                const poly = L.polyline(latLngs, { color: '#16A34A', weight: 5, opacity: 0.9 }).addTo(routeGroup);
                map.fitBounds(poly.getBounds(), { padding: [55, 55], maxZoom: 16 });
                setRouteInfo({
                    distanceKm: Math.max(0.1, route.distance / 1000).toFixed(1),
                    durationMin: Math.max(1, Math.round(route.duration / 60)),
                    isFallback: false,
                });
            })
            .catch((err) => {
                if (err?.name !== 'AbortError') {
                    drawFallback();
                }
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setLoadingRoute(false);
                }
            });

        return () => controller.abort();
    }, [bLat, bLng, selectedDelivery?.id, selectedDelivery?.latitude, selectedDelivery?.longitude]);

    return (
        <div className="space-y-2">
            <div className="relative isolate z-0 rounded-2xl overflow-hidden border border-slate-300 bg-slate-100" style={{ height }}>
                <div ref={mapDivRef} className="w-full h-full" />

                <div className="pointer-events-none absolute top-2.5 left-2.5 z-[400] flex flex-wrap items-center gap-1.5">
                    <span className="px-2.5 py-1 rounded-full bg-white/95 border border-slate-200 text-[11px] font-semibold text-emerald-700 shadow-xs">
                        ● Toko
                    </span>
                    <span className="px-2.5 py-1 rounded-full bg-white/95 border border-slate-200 text-[11px] font-semibold text-amber-700 shadow-xs">
                        ● Jemput
                    </span>
                    <span className="px-2.5 py-1 rounded-full bg-white/95 border border-slate-200 text-[11px] font-semibold text-blue-700 shadow-xs">
                        ● Antar
                    </span>
                </div>

                {selectedDelivery && (
                    <div className="absolute bottom-2.5 left-2.5 right-2.5 z-[400] bg-white/95 backdrop-blur rounded-xl border border-slate-200 px-3.5 py-2.5 shadow-md flex flex-wrap items-center justify-between gap-2 text-xs">
                        <div>
                            <div className="font-bold text-slate-900 flex items-center gap-1.5">
                                <Navigation className="w-3.5 h-3.5 text-emerald-600" />
                                <span>
                                    {selectedDelivery.direction === 'pickup' ? 'Rute Jemput' : 'Rute Antar'}: {selectedDelivery.customer_name}
                                </span>
                            </div>
                            <div className="text-slate-600 mt-0.5">
                                {loadingRoute ? (
                                    'Menghitung rute jalan...'
                                ) : routeInfo ? (
                                    <>
                                        Jarak <strong>{routeInfo.distanceKm} km</strong> • Estimasi{' '}
                                        <strong>{routeInfo.durationMin} menit</strong>
                                        {routeInfo.isFallback ? ' (garis lurus)' : ' via jalan raya'}
                                    </>
                                ) : (
                                    'Pilih pin pada peta untuk melihat rute'
                                )}
                            </div>
                        </div>

                        <a
                            href={`https://www.google.com/maps/dir/?api=1&destination=${selectedDelivery.latitude},${selectedDelivery.longitude}`}
                            target="_blank"
                            rel="noreferrer"
                            className="px-3 py-1.5 rounded-lg bg-blue-700 hover:bg-blue-800 text-white font-semibold inline-flex items-center gap-1.5 shrink-0"
                        >
                            <span>Buka Google Maps</span>
                            <ExternalLink className="w-3.5 h-3.5" />
                        </a>
                    </div>
                )}

                {!selectedDelivery && mappedDeliveries.length === 0 && (
                    <div className="pointer-events-none absolute bottom-2.5 left-2.5 z-[400] bg-white/95 rounded-lg border border-slate-200 px-3 py-1.5 text-xs text-slate-600 shadow-xs">
                        Belum ada tugas kurir dengan titik koordinat pin. Klik Edit / + Jadwal Jemput Baru untuk menandai lokasi.
                    </div>
                )}
            </div>
        </div>
    );
}
