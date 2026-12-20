// Maps (route history, live trip page, GPS analytics, live map), on Leaflet. Data comes from data attributes.
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

// Leaflet puts a string tooltip in as HTML; labels hold typed place names and addresses, so pass text only.
const text = (value) => Object.assign(document.createElement('span'), { textContent: value ?? '' });

const color = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;

function draw(el) {
    const { points = [], stops = [], overspeeds = [], circles = [], labels = {} } = JSON.parse(el.dataset.routeMap);
    const map = L.map(el, { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);

    const primary = color('--bs-primary', '#3346D3');
    const accent = color('--movo-accent', '#0D9488');
    const danger = color('--bs-danger', '#C2302B');
    const dot = (latLng, options, label) => L.circleMarker(latLng, { weight: 3, fillOpacity: 1, ...options }).bindTooltip(text(label)).addTo(map);

    const line = L.polyline(points, { color: primary, weight: 4, opacity: 0.85 }).addTo(map);
    stops.forEach((s) => dot([s.lat, s.lng], { radius: 6, color: primary, fillColor: '#fff' }, s.label));
    overspeeds.forEach((o) => dot([o.lat, o.lng], { radius: 5, color: danger, fillColor: danger }, o.label));
    // Circles in metres: places by visits, where the vehicle drives most.
    circles.forEach((c) => L.circle([c.lat, c.lng], { radius: c.radius, color: accent, fillColor: accent, fillOpacity: 0.3, weight: 1 })
        .bindTooltip(text(c.label)).addTo(map));
    let last = null;
    if (points.length) {
        dot(points[0], { radius: 7, color: accent, fillColor: accent }, labels.start ?? 'Start of the day');
        last = dot(points[points.length - 1], { radius: 7, color: accent, fillColor: '#fff' }, labels.end ?? 'Last position');
    }

    const all = [...points, ...circles.map((c) => [c.lat, c.lng])];
    if (all.length > 1) {
        map.fitBounds(L.latLngBounds(all), { padding: [24, 24], maxZoom: 16 });
    } else if (all.length === 1) {
        map.setView(all[0], 15);
    } else {
        map.setView([22, 79], 4);   // no fix yet: show India
    }

    // New points from a refresh; the view stays where the person left it.
    return (next) => {
        if (!last) return false;
        line.setLatLngs(next);
        if (next.length) last.setLatLng(next[next.length - 1]);
        return true;
    };
}

document.querySelectorAll('[data-route-map]').forEach((el) => { el.routeMapUpdate = draw(el); });

// Live trip page: every 30 s; a change of state (started, ended) reloads the page.
document.querySelectorAll('[data-share-refresh]').forEach((box) => {
    setInterval(async () => {
        try {
            const res = await fetch(box.dataset.shareRefresh, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            const map = box.querySelector('[data-route-map]');
            if (data.state !== box.dataset.state || (map && data.points.length && !map.routeMapUpdate(data.points))) {
                window.location.reload();
                return;
            }
            box.querySelector('[data-share-summary]').innerHTML = data.summary;
        } catch {
            // offline for a moment: try again next time
        }
    }, 30000);
});

// Live map: every vehicle as a dot coloured by state, its last two hours as a line, named places shaded.
// Livewire leaves the map alone (wire:ignore) and swaps the data-fleet attribute on each refresh.
document.querySelectorAll('[data-fleet-map]').forEach((el) => {
    const source = document.querySelector(el.dataset.fleetMap);
    const map = L.map(el, { scrollWheelZoom: false });
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);
    const layer = L.layerGroup().addTo(map);
    const tone = (name) => color(name === 'neutral' ? '--bs-secondary' : `--bs-${name}`, '#6B7280');
    let fitted = false;
    let selected = null;
    // On phones the vehicle panel covers the bottom of the map: move the view up so the vehicles stay in sight.
    const liftAbovePanel = () => {
        const panel = document.querySelector('.map-sheet');
        if (panel && getComputedStyle(panel).position === 'fixed') map.panBy([0, panel.offsetHeight / 2], { animate: false });
    };

    const render = () => {
        const { vehicles, places, selected: next } = JSON.parse(source.dataset.fleet);
        layer.clearLayers();
        places.forEach((p) => L.circle([p.lat, p.lng], { radius: p.radius, color: tone('neutral'), weight: 1, fillOpacity: 0.12 })
            .bindTooltip(text(p.name)).addTo(layer));
        vehicles.forEach((v) => {
            const c = tone(v.tone);
            if (v.trail.length > 1) L.polyline(v.trail, { color: c, weight: 3, opacity: 0.6 }).addTo(layer);
            L.circleMarker([v.lat, v.lng], { radius: v.id === next ? 10 : 8, color: '#fff', weight: 2, fillColor: c, fillOpacity: 1 })
                .bindTooltip(text(`${v.reg} · ${v.label}`), { permanent: vehicles.length <= 5, direction: 'top', offset: [0, -10], className: 'map-pill' }).addTo(layer);
        });

        const dots = vehicles.map((v) => [v.lat, v.lng]);
        const chosen = vehicles.find((v) => v.id === next);
        if (!fitted) {
            if (dots.length > 1) map.fitBounds(dots, { padding: [32, 32], maxZoom: 15 });
            else if (dots.length === 1) map.setView(dots[0], 14);
            else map.setView([22, 79], 4);
            fitted = true;
            liftAbovePanel();
        } else if (next !== selected && chosen) {
            map.panTo([chosen.lat, chosen.lng], { animate: false });   // a vehicle picked in the list
            liftAbovePanel();
        }
        selected = next;
    };
    render();
    new MutationObserver(render).observe(source, { attributes: true, attributeFilter: ['data-fleet'] });
});

// Trip planner: place suggestions from the server (it holds the Google key) into a shared <datalist>.
document.querySelectorAll('[data-place-search]').forEach((input) => {
    const list = document.getElementById(input.getAttribute('list'));
    const session = crypto.randomUUID?.() ?? String(Date.now());   // one billing session per box
    let timer;
    input.addEventListener('input', () => {
        clearTimeout(timer);
        if (input.value.trim().length < 3) return;
        timer = setTimeout(async () => {
            try {
                const url = `${input.dataset.placeSearch}?${new URLSearchParams({ q: input.value.trim(), session })}`;
                const res = await fetch(url, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                list.replaceChildren(...(await res.json()).map((text) => Object.assign(document.createElement('option'), { value: text })));
            } catch {
                // no suggestions this time; typing a place still works
            }
        }, 300);
    });
});
