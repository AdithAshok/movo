// One small map API for MOVO's pages, on Google Maps when the business has a browser key (meta google-maps-key),
// otherwise on Leaflet with OpenStreetMap. Pages draw with: fit, view, panBy, panTo, shows, line, dot, circle, vehicle.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

const meta = (name) => document.querySelector(`meta[name="${name}"]`)?.content || '';
const dark = () => document.documentElement.dataset.bsTheme === 'dark';

// Text only, never HTML: labels hold typed place names and addresses.
const el = (tag, className, text) => Object.assign(document.createElement(tag), { className, textContent: text ?? '' });

/** The vehicle: an arrow that turns with the road, with a dark label above it. */
function vehicleIcon(color, label) {
    const box = el('div', 'map-vehicle');
    const pill = el('span', 'map-vehicle-label', label);
    const arrow = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    arrow.setAttribute('viewBox', '0 0 24 24');
    arrow.setAttribute('class', 'map-vehicle-arrow');
    arrow.innerHTML = `<circle cx="12" cy="12" r="11" fill="${color}" stroke="#fff" stroke-width="2"/><path d="M12 5l5 12-5-3-5 3z" fill="#fff"/>`;
    box.append(pill, arrow);
    if (!label) pill.hidden = true;
    return { box, pill, arrow };
}

function dotIcon(o) {
    const box = el('div', 'map-dot');
    const size = (o.radius ?? 7) * 2;
    Object.assign(box.style, { width: `${size}px`, height: `${size}px`, background: o.fill ?? o.color, borderColor: o.color });
    if (o.pill) box.append(el('span', 'map-vehicle-label map-dot-label', o.label));
    return box;
}

// ---------------------------------------------------------------- Google Maps
let googleReady;
function loadGoogle(key) {
    googleReady ??= new Promise((resolve, reject) => {
        window.__movoMapsReady = resolve;
        const script = document.createElement('script');
        script.src = `https://maps.googleapis.com/maps/api/js?${new URLSearchParams({ key, v: 'weekly', loading: 'async', callback: '__movoMapsReady', region: 'IN', language: 'en' })}`;
        script.async = true;
        script.onerror = () => reject(new Error('Google Maps did not load'));
        document.head.append(script);
    }).then(() => Promise.all([google.maps.importLibrary('maps'), google.maps.importLibrary('marker')]));
    return googleReady;
}

async function googleMap(node, options) {
    await loadGoogle(meta('google-maps-key'));
    const { Map, Polyline, Circle, TrafficLayer } = google.maps;
    const { AdvancedMarkerElement } = google.maps.marker;
    const map = new Map(node, {
        mapId: meta('google-maps-map-id') || 'DEMO_MAP_ID',
        center: { lat: 22, lng: 79 },
        zoom: 4,
        colorScheme: dark() ? 'DARK' : 'LIGHT',
        gestureHandling: options.greedy ? 'greedy' : 'cooperative',
        // Full-screen phone maps keep the map clear: Traffic and Satellite are chips on the page instead (traffic(), satellite()).
        mapTypeControl: !options.compact,
        mapTypeControlOptions: { mapTypeIds: ['roadmap', 'hybrid'] },
        streetViewControl: !options.compact,
        fullscreenControl: !options.compact,
        zoomControl: !options.compact,
        clickableIcons: false,
    });

    // Traffic on and off, like in Google Maps.
    const traffic = new TrafficLayer();
    if (!options.compact) {
        const button = el('button', 'map-control', 'Traffic');
        button.type = 'button';
        button.setAttribute('aria-pressed', 'false');
        button.addEventListener('click', () => {
            const on = button.getAttribute('aria-pressed') !== 'true';
            traffic.setMap(on ? map : null);
            button.setAttribute('aria-pressed', String(on));
        });
        map.controls[google.maps.ControlPosition.TOP_RIGHT].push(button);
    }

    const ll = ([lat, lng]) => ({ lat: Number(lat), lng: Number(lng) });
    const marker = (latLng, content, title, z = 1) => new AdvancedMarkerElement({ map, position: ll(latLng), content, title: title ?? '', zIndex: z });

    return {
        fit(points, maxZoom = 16) {
            if (points.length === 1) return this.view(points[0], Math.min(15, maxZoom));
            if (!points.length) return this.view([22, 79], 4);
            const bounds = new google.maps.LatLngBounds();
            points.forEach((p) => bounds.extend(ll(p)));
            map.fitBounds(bounds, 32);
            google.maps.event.addListenerOnce(map, 'idle', () => map.getZoom() > maxZoom && map.setZoom(maxZoom));
        },
        view(latLng, zoom) { map.setCenter(ll(latLng)); map.setZoom(zoom); },
        traffic(on) { traffic.setMap(on ? map : null); },
        satellite(on) { map.setMapTypeId(on ? 'hybrid' : 'roadmap'); },
        panBy(x, y) { map.panBy(x, y); },
        panTo(latLng) { map.panTo(ll(latLng)); },
        shows(latLng) { return map.getBounds()?.contains(ll(latLng)) ?? true; },
        line(path, o = {}) {
            const line = new Polyline({ map, path: path.map(ll), strokeColor: o.color, strokeWeight: o.weight ?? 4, strokeOpacity: o.opacity ?? 0.85 });
            return { set: (next) => line.setPath(next.map(ll)), remove: () => line.setMap(null) };
        },
        dot(latLng, o = {}) {
            const m = marker(latLng, dotIcon(o), o.label, 2);
            return { move: (p) => { m.position = ll(p); }, remove: () => { m.map = null; } };
        },
        circle(latLng, radius, o = {}) {
            const c = new Circle({ map, center: ll(latLng), radius, strokeColor: o.color, strokeWeight: 1, fillColor: o.color, fillOpacity: o.opacity ?? 0.2 });
            return { remove: () => c.setMap(null) };
        },
        vehicle(latLng, o = {}) {
            const icon = vehicleIcon(o.color, o.label);
            const m = marker(latLng, icon.box, o.label, 3);
            return vehicleHandle(icon, (p) => { m.position = ll(p); }, () => { m.map = null; });
        },
    };
}

// ---------------------------------------------------------------- Leaflet (no key)
function leafletMap(node, options) {
    const map = L.map(node, { scrollWheelZoom: false, zoomControl: !options.compact });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    const marker = (latLng, html, title, z) => L.marker(latLng, { icon: L.divIcon({ html, className: '', iconSize: null }), title: title ?? '', zIndexOffset: z * 100, keyboard: false }).addTo(map);

    return {
        fit(points, maxZoom = 16) {
            if (points.length > 1) map.fitBounds(L.latLngBounds(points), { padding: [32, 32], maxZoom });
            else this.view(points[0] ?? [22, 79], points.length ? Math.min(15, maxZoom) : 4);
        },
        view(latLng, zoom) { map.setView(latLng, zoom); },
        panBy(x, y) { map.panBy([x, y], { animate: false }); },
        panTo(latLng) { map.panTo(latLng, { animate: false }); },
        shows(latLng) { return map.getBounds().pad(-0.1).contains(latLng); },
        line(path, o = {}) {
            const line = L.polyline(path, { color: o.color, weight: o.weight ?? 4, opacity: o.opacity ?? 0.85 }).addTo(map);
            return { set: (next) => line.setLatLngs(next), remove: () => line.remove() };
        },
        dot(latLng, o = {}) {
            const m = marker(latLng, dotIcon(o), o.label, 2);
            return { move: (p) => m.setLatLng(p), remove: () => m.remove() };
        },
        circle(latLng, radius, o = {}) {
            const c = L.circle(latLng, { radius, color: o.color, fillColor: o.color, fillOpacity: o.opacity ?? 0.2, weight: 1 }).addTo(map);
            if (o.label) c.bindTooltip(el('span', '', o.label));
            return { remove: () => c.remove() };
        },
        vehicle(latLng, o = {}) {
            const icon = vehicleIcon(o.color, o.label);
            const m = marker(latLng, icon.box, o.label, 3);
            return vehicleHandle(icon, (p) => m.setLatLng(p), () => m.remove());
        },
    };
}

function vehicleHandle(icon, move, remove) {
    return {
        move,
        remove,
        turn(degrees) { icon.arrow.style.transform = `rotate(${degrees}deg)`; },
        label(text) { icon.pill.textContent = text ?? ''; icon.pill.hidden = !text; },
    };
}

/**
 * A map in node. options: greedy (one finger moves the map: full-screen phone maps), compact (no zoom,
 * full-screen or Street View buttons). Falls back to OpenStreetMap if Google cannot load.
 */
export async function createMap(node, options = {}) {
    if (meta('google-maps-key')) {
        try {
            return await googleMap(node, options);
        } catch {
            node.replaceChildren();   // Google failed (offline, bad key): show the free map instead
        }
    }
    return leafletMap(node, options);
}

/** Compass bearing from a to b, in degrees, for turning the vehicle arrow. */
export function bearing([lat1, lng1], [lat2, lng2]) {
    const rad = Math.PI / 180;
    const y = Math.sin((lng2 - lng1) * rad) * Math.cos(lat2 * rad);
    const x = Math.cos(lat1 * rad) * Math.sin(lat2 * rad) - Math.sin(lat1 * rad) * Math.cos(lat2 * rad) * Math.cos((lng2 - lng1) * rad);
    return (Math.atan2(y, x) / rad + 360) % 360;
}

/** Straight-line km between two points. */
export function km([lat1, lng1], [lat2, lng2]) {
    const rad = Math.PI / 180;
    const a = Math.sin(((lat2 - lat1) * rad) / 2) ** 2 + Math.cos(lat1 * rad) * Math.cos(lat2 * rad) * Math.sin(((lng2 - lng1) * rad) / 2) ** 2;
    return 12742 * Math.asin(Math.sqrt(a));
}
