// Maps (route history with playback, live trip page, GPS analytics, live map, trip planner). Data comes from
// data attributes; drawing goes through maps.js (Google Maps with a key, OpenStreetMap without).
import { bearing, createMap, km } from './maps';

const color = (name, fallback) => getComputedStyle(document.documentElement).getPropertyValue(name).trim() || fallback;

async function draw(el) {
    const { points = [], stops = [], overspeeds = [], circles = [], labels = {}, playback = [] } = JSON.parse(el.dataset.routeMap);
    const map = await createMap(el);
    const primary = color('--bs-primary', '#3346D3');
    const accent = color('--movo-accent', '#0D9488');
    const danger = color('--bs-danger', '#C2302B');

    const line = map.line(points, { color: primary, weight: 4, opacity: playback.length ? 0.35 : 0.85 });
    stops.forEach((s) => map.dot([s.lat, s.lng], { radius: 6, color: primary, fill: '#fff', label: s.label }));
    overspeeds.forEach((o) => map.dot([o.lat, o.lng], { radius: 5, color: danger, label: o.label }));
    // Circles in metres: places by visits, where the vehicle drives most.
    circles.forEach((c) => map.circle([c.lat, c.lng], c.radius, { color: accent, opacity: 0.3, label: c.label }));
    let last = null;
    if (points.length) {
        map.dot(points[0], { radius: 7, color: accent, label: labels.start ?? 'Start of the day' });
        last = map.vehicle(points[points.length - 1], { color: accent, label: labels.end ?? '' });
        if (points.length > 1) last.turn(bearing(points[points.length - 2], points[points.length - 1]));
    }
    map.fit([...points, ...circles.map((c) => [c.lat, c.lng])]);

    const controls = el.closest('[data-playback-box]')?.querySelector('[data-playback]');
    if (controls && playback.length > 1 && last) playbackOn(map, controls, playback, last, primary);

    // New points from a refresh (live trip page); the view stays where the person left it.
    return (next) => {
        if (!last) return false;
        line.set(next);
        if (next.length) last.move(next[next.length - 1]);
        if (next.length > 1) last.turn(bearing(next[next.length - 2], next[next.length - 1]));
        return true;
    };
}

/**
 * Playback: the vehicle drives the day again, fix by fix, smoothly in between. A fix is [unix time, lat, lng, km/h, ignition].
 * The rate is fixes per second, so a long stop (no fixes while parked) passes as quickly as one minute of driving.
 */
function playbackOn(map, box, fixes, vehicle, color) {
    const play = box.querySelector('[data-play]');
    const scrub = box.querySelector('[data-scrub]');
    const rate = box.querySelector('[data-rate]');
    const readout = box.querySelector('[data-readout]');
    const timeFormat = new Intl.DateTimeFormat('en-IN', { hour: 'numeric', minute: '2-digit', timeZone: box.dataset.timezone || undefined });
    const pos = fixes.map((f) => [f[1], f[2]]);
    const kmTo = [0];
    for (let i = 1; i < pos.length; i++) kmTo[i] = kmTo[i - 1] + km(pos[i - 1], pos[i]);
    const driven = map.line([pos[0]], { color, weight: 5, opacity: 0.95 });
    scrub.max = String(fixes.length - 1);
    let at = 0;
    let playing = false;
    let lastFrame = 0;

    const show = (x) => {
        at = Math.max(0, Math.min(x, fixes.length - 1));
        const i = Math.min(Math.floor(at), fixes.length - 2);
        const p = at - i;
        const [a, b] = [pos[i], pos[i + 1]];
        const here = [a[0] + (b[0] - a[0]) * p, a[1] + (b[1] - a[1]) * p];
        vehicle.move(here);
        if (playing && !map.shows(here)) map.panTo(here);   // follow the vehicle when it drives out of view
        if (a[0] !== b[0] || a[1] !== b[1]) vehicle.turn(bearing(a, b));
        driven.set([...pos.slice(0, i + 1), here]);
        const f = fixes[p < 0.5 ? i : i + 1];
        const time = timeFormat.format(new Date((fixes[i][0] + (fixes[i + 1][0] - fixes[i][0]) * p) * 1000));
        vehicle.label(`${time} · ${f[3]} km/h`);
        readout.textContent = `${time} · ${f[3]} km/h · ignition ${f[4] === null ? 'not reported' : f[4] ? 'on' : 'off'} · ${(kmTo[i] + (kmTo[i + 1] - kmTo[i]) * p).toFixed(1)} km`;
        scrub.value = String(at);
    };
    const frame = (now) => {
        if (!playing) return;
        at += ((now - lastFrame) / 1000) * Number(rate.value);
        lastFrame = now;
        if (at >= fixes.length - 1) {
            show(fixes.length - 1);
            setPlaying(false);
            return;
        }
        show(at);
        requestAnimationFrame(frame);
    };
    const setPlaying = (on) => {
        playing = on;
        play.setAttribute('aria-pressed', String(on));
        play.querySelector('[data-label]').textContent = on ? 'Pause' : 'Play';
        play.classList.toggle('is-playing', on);
        if (on) {
            if (at >= fixes.length - 1) at = 0;
            lastFrame = performance.now();
            requestAnimationFrame(frame);
        }
    };

    play.addEventListener('click', () => setPlaying(!playing));
    scrub.addEventListener('input', () => show(Number(scrub.value)));
    box.hidden = false;
    show(0);
}

document.querySelectorAll('[data-route-map]').forEach(async (el) => { el.routeMapUpdate = await draw(el); });

// Live trip page: every 30 s; a change of state (started, ended) reloads the page.
document.querySelectorAll('[data-share-refresh]').forEach((box) => {
    setInterval(async () => {
        try {
            const res = await fetch(box.dataset.shareRefresh, { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            const map = box.querySelector('[data-route-map]');
            if (data.state !== box.dataset.state || (map && data.points.length && !map.routeMapUpdate?.(data.points))) {
                window.location.reload();
                return;
            }
            box.querySelector('[data-share-summary]').innerHTML = data.summary;
        } catch {
            // offline for a moment: try again next time
        }
    }, 30000);
});

// Live map: every vehicle as an arrow coloured by state, its last two hours as a line, named places shaded.
// Livewire leaves the map alone (wire:ignore) and swaps the data-fleet attribute on each refresh.
document.querySelectorAll('[data-fleet-map]').forEach(async (el) => {
    const source = document.querySelector(el.dataset.fleetMap);
    const phone = matchMedia('(max-width: 991.98px)').matches;
    const map = await createMap(el, { greedy: phone, compact: phone });
    // Phone chips "Traffic" and "Satellite" (Google maps only; the free map has neither).
    document.querySelectorAll('[data-map-layer]').forEach((chip) => {
        if (!map.traffic) { chip.hidden = true; return; }
        chip.addEventListener('click', () => {
            const on = chip.getAttribute('aria-pressed') !== 'true';
            chip.setAttribute('aria-pressed', String(on));
            chip.classList.toggle('active', on);
            map[chip.dataset.mapLayer](on);
        });
    });
    const tone = (name) => color(name === 'neutral' ? '--bs-secondary' : `--bs-${name}`, '#6B7280');
    let places = [];
    const tracks = new Map();   // vehicle id → { arrow, line, tone, at, target, t, frame }
    let fitted = false;
    let selected = null;
    // On phones the vehicle panel covers the bottom of the map: move the view up so the vehicles stay in sight.
    const liftAbovePanel = () => {
        const panel = document.querySelector('.map-sheet');
        if (panel && getComputedStyle(panel).position === 'fixed') map.panBy(0, panel.offsetHeight / 2);
    };
    const same = (a, b) => Math.abs(a[0] - b[0]) < 1e-7 && Math.abs(a[1] - b[1]) < 1e-7;

    // A new fix: the arrow drives along the road it took, over the time between the two fixes, so a moving
    // vehicle looks moving (as in Google Maps) instead of jumping once a minute. It runs a fix behind.
    const glide = (track, path, before, ms) => {
        cancelAnimationFrame(track.frame);
        const legs = path.slice(1).map((p, i) => km(path[i], p));
        const total = legs.reduce((a, b) => a + b, 0);
        const step = (now) => {
            let left = total * Math.min(1, (now - start) / ms);
            let i = 0;
            while (i < legs.length - 1 && left > legs[i]) left -= legs[i++];
            const [a, b] = [path[i], path[i + 1]];
            const f = legs[i] ? Math.min(1, left / legs[i]) : 1;
            track.at = [a[0] + (b[0] - a[0]) * f, a[1] + (b[1] - a[1]) * f];
            track.arrow.move(track.at);
            if (legs[i]) track.arrow.turn(bearing(a, b));
            track.line.set([...before, ...path.slice(1, i + 1), track.at]);
            if (f < 1 || i < legs.length - 1) track.frame = requestAnimationFrame(step);
        };
        const start = performance.now();
        // Too far (a gap in the signal) or a hidden tab: jump straight there.
        if (!total || total > 3 || document.hidden) ms = 1;
        track.frame = requestAnimationFrame(step);
    };

    const render = () => {
        const { vehicles, places: shaded, selected: next } = JSON.parse(source.dataset.fleet);
        places.forEach((item) => item.remove());
        places = shaded.map((p) => map.circle([p.lat, p.lng], p.radius, { color: tone('neutral'), opacity: 0.12, label: p.name }));

        const shown = new Set(vehicles.map((v) => v.id));
        tracks.forEach((track, id) => {
            if (shown.has(id)) return;
            cancelAnimationFrame(track.frame);
            track.arrow.remove();
            track.line.remove();
            tracks.delete(id);
        });
        vehicles.forEach((v) => {
            const target = [v.lat, v.lng];
            const label = vehicles.length <= 5 || v.id === next ? `${v.reg} · ${v.label}` : '';
            let track = tracks.get(v.id);
            if (track && track.tone !== v.tone) {   // a new state is a new colour: draw it again
                cancelAnimationFrame(track.frame);
                track.arrow.remove();
                track.line.remove();
                track = null;
            }
            if (!track) {
                const c = tone(v.tone);
                track = { tone: v.tone, at: target, target, t: v.t, frame: 0,
                    line: map.line(v.trail, { color: c, weight: 3, opacity: 0.6 }),
                    arrow: map.vehicle(target, { color: c, label }) };
                if (v.trail.length > 1) track.arrow.turn(bearing(v.trail[v.trail.length - 2], v.trail[v.trail.length - 1]));
                tracks.set(v.id, track);
                return;
            }
            track.arrow.label(label);
            if (v.t <= track.t) return;
            // The road since the last fix: trail points after it (a phone fix is not in the trail: straight there).
            let from = -1;
            for (let i = v.trail.length - 1; i >= 0; i--) if (same(v.trail[i], track.target)) { from = i; break; }
            const road = from < 0 ? [] : v.trail.slice(from + 1);
            if (!road.length || !same(road[road.length - 1], target)) road.push(target);
            glide(track, [track.at, ...road], from < 0 ? v.trail : v.trail.slice(0, from + 1), Math.min(v.t - track.t, 60) * 1000);
            track.target = target;
            track.t = v.t;
        });

        const chosen = vehicles.find((v) => v.id === next);
        if (!fitted) {
            map.fit(vehicles.map((v) => [v.lat, v.lng]), 15);
            fitted = true;
            liftAbovePanel();
        } else if (next !== selected && chosen) {
            map.panTo(tracks.get(chosen.id).at);   // a vehicle picked in the list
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
