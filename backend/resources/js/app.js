import '@fontsource-variable/inter';
import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;

const root = document.documentElement;
const store = {
    get: (key) => { try { return localStorage.getItem(key); } catch { return null; } },
    set: (key, value) => { try { localStorage.setItem(key, value); } catch { /* private mode: not persisted */ } },
};

// Theme: system | light | dark. The inline script in the layout head sets it before first paint.
const prefersDark = window.matchMedia('(prefers-color-scheme: dark)');
let theme = store.get('movo-theme') || 'system';

function applyTheme() {
    root.dataset.bsTheme = theme === 'dark' || (theme === 'system' && prefersDark.matches) ? 'dark' : 'light';
    document.querySelectorAll('[data-theme-choice]').forEach((el) => {
        el.setAttribute('aria-checked', String(el.dataset.themeChoice === theme));
    });
}
prefersDark.addEventListener('change', applyTheme);
document.addEventListener('DOMContentLoaded', () => {
    applyTheme();
    const collapsed = root.classList.contains('sidebar-collapsed');
    document.querySelectorAll('[data-sidebar-collapse]').forEach((el) => el.setAttribute('aria-expanded', String(!collapsed)));
});

document.addEventListener('click', (event) => {
    const choice = event.target.closest('[data-theme-choice]');
    if (choice) {
        theme = choice.dataset.themeChoice;
        store.set('movo-theme', theme);
        applyTheme();
    }

    const copy = event.target.closest('[data-copy]');
    if (copy) {
        // No clipboard API off HTTPS (e.g. a phone on the office network).
        (navigator.clipboard ? navigator.clipboard.writeText(copy.dataset.copy) : Promise.reject(new Error('no clipboard')))
            .then(() => window.movoToast('Copied'), () => window.movoToast('Could not copy: select the link and copy it', 'danger'));
    }

    const collapse = event.target.closest('[data-sidebar-collapse]');
    if (collapse) {
        const collapsed = root.classList.toggle('sidebar-collapsed');
        store.set('movo-sidebar', collapsed ? 'collapsed' : 'expanded');
        collapse.setAttribute('aria-expanded', String(!collapsed));
    }
});

// Toasts: movoToast('Saved', 'success') or a browser event { message, tone } (Livewire: $this->dispatch('toast', ...)).
window.movoToast = (message, tone = 'success') => {
    const container = document.getElementById('toasts');
    if (!container) return;
    const el = document.createElement('div');
    el.className = 'toast align-items-center';
    el.setAttribute('role', tone === 'danger' ? 'alert' : 'status');
    el.style.borderInlineStart = `4px solid var(--movo-${tone})`;
    el.innerHTML = `<div class="d-flex"><div class="toast-body"></div>
        <button type="button" class="btn-close me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button></div>`;
    el.querySelector('.toast-body').textContent = message;
    container.append(el);
    el.addEventListener('hidden.bs.toast', () => el.remove());
    new bootstrap.Toast(el, { delay: tone === 'danger' ? 8000 : 4000 }).show();
};
window.addEventListener('toast', (event) => window.movoToast(event.detail.message, event.detail.tone));

// Example buttons that put their text into a field (MOVO AI's example questions).
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-fill]');
    if (!button) return;
    const field = document.querySelector(button.dataset.fill);
    field.value = button.dataset.value;
    field.focus();
});

// A form in a modal that failed validation comes back with the modal closed: reopen it so its errors are seen.
document.addEventListener('DOMContentLoaded', () => {
    const invalid = document.querySelector('.modal .is-invalid');
    if (invalid) bootstrap.Modal.getOrCreateInstance(invalid.closest('.modal')).show();
});

// Livewire request failures: a short message instead of a blank or debug modal. 419 (expired page) keeps Livewire's own prompt.
document.addEventListener('livewire:init', () => {
    window.Livewire.hook('request', ({ fail }) => {
        fail(({ status, preventDefault }) => {
            if (status === 419) return;
            preventDefault();
            window.movoToast(status === 403 ? 'You do not have access to do that.' : 'Something went wrong. Check your connection and try again.', 'danger');
        });
    });
});

// "49s ago" counts up between refreshes: <span data-ago="unix seconds">, as Carbon's short diffForHumans.
setInterval(() => document.querySelectorAll('[data-ago]').forEach((el) => {
    const s = Math.max(1, Math.round(Date.now() / 1000 - el.dataset.ago));
    if (s < 86400) el.textContent = s < 60 ? `${s}s ago` : s < 3600 ? `${Math.floor(s / 60)}m ago` : `${Math.floor(s / 3600)}h ago`;
}), 1000);

// <div id="…" data-refresh="30">: reloaded from the same page every 30 s while the page is in front.
document.querySelectorAll('[data-refresh]').forEach((box) => setInterval(async () => {
    if (document.hidden) return;
    const html = await fetch(location.href).then((r) => (r.ok && !r.redirected ? r.text() : null)).catch(() => null);
    const fresh = html && new DOMParser().parseFromString(html, 'text/html').getElementById(box.id);
    if (fresh) box.innerHTML = fresh.innerHTML;
}, box.dataset.refresh * 1000));

// Parts that load only when wanted, to keep phone pages light: <details data-lazy="url"> fetches its body the
// first time it is opened; any other [data-lazy] box loads when it is on screen (desktop-only parts never load on phones).
function loadLazy(box) {
    if (box.dataset.lazyState) return;
    box.dataset.lazyState = 'loading';
    const body = box.querySelector(':scope > .m-fold-body') || box;
    fetch(box.dataset.lazy, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then((r) => (r.ok && !r.redirected ? r.text() : Promise.reject(new Error(String(r.status)))))
        .then((html) => { body.innerHTML = html; box.dataset.lazyState = 'done'; })
        .catch(() => { delete box.dataset.lazyState; body.innerHTML = '<p class="lazy-wait">Could not load. Close and open it again.</p>'; });
}
document.addEventListener('toggle', (event) => {
    if (event.target.matches?.('details[data-lazy]') && event.target.open) loadLazy(event.target);
}, true);
document.querySelectorAll('[data-lazy]').forEach((box) => {
    if (box.tagName === 'DETAILS' ? box.open : box.offsetParent !== null) loadLazy(box);
});

// A tap shows at once: a thin bar at the top (html.is-loading) until the next page is in. Pages that never
// come (a download, a cancelled form) clear it after 8 s; Back from the next page clears it too (pageshow).
let loadingTimer;
const startLoading = () => {
    root.classList.add('is-loading');
    clearTimeout(loadingTimer);
    loadingTimer = setTimeout(() => root.classList.remove('is-loading'), 8000);
};
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');
    if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) return;
    if (link.target || link.hasAttribute('download') || link.hasAttribute('data-bs-toggle') || link.origin !== location.origin) return;
    if (link.pathname === location.pathname && link.search === location.search && link.hash) return;   // a jump on this page
    startLoading();
});
document.addEventListener('submit', (event) => { if (!event.defaultPrevented && !event.target.target) startLoading(); });
window.addEventListener('pageshow', () => root.classList.remove('is-loading'));

// Shows public/offline.html instead of the browser's error when the phone has no internet.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}

// Alerts on this phone (web push). <div data-push="ask|settings">: "ask" boxes hide once alerts are on, blocked or put off.
const pushKey = document.querySelector('meta[name=vapid-key]')?.content;
const pushBoxes = document.querySelectorAll('[data-push]');
const savePush = (method, subscription) => fetch('/push', {
    method,
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
    body: JSON.stringify(subscription.toJSON()),
});
async function showPush() {
    const subscription = await (await navigator.serviceWorker.ready).pushManager.getSubscription();
    const state = subscription ? 'on' : Notification.permission === 'denied' ? 'blocked' : 'off';
    pushBoxes.forEach((box) => {
        box.dataset.state = state;
        box.hidden = box.dataset.push === 'ask' && (state !== 'off' || store.get('movo-push-later') === '1');
    });
    return subscription;
}
if (pushKey && pushBoxes.length && 'PushManager' in window && 'serviceWorker' in navigator) {
    // shortcut: a shared phone keeps the last person's alerts until the next one opens a page with this box; staff phones are personal.
    showPush().then((subscription) => subscription && savePush('POST', subscription));
    document.addEventListener('click', async (event) => {
        if (event.target.closest('[data-push-later]')) {
            store.set('movo-push-later', '1');
            showPush();
            return;
        }
        const on = event.target.closest('[data-push-on]');
        const off = event.target.closest('[data-push-off]');
        if (!on && !off) return;
        (on || off).disabled = true;
        const registration = await navigator.serviceWorker.ready;
        try {
            if (on) {
                const key = Uint8Array.from(atob(pushKey.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
                const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
                if (!(await savePush('POST', subscription)).ok) throw new Error('not saved');
                window.movoToast('Alerts are on for this phone');
            } else {
                const subscription = await registration.pushManager.getSubscription();
                if (subscription) await savePush('DELETE', subscription).then(() => subscription.unsubscribe());
                window.movoToast('Alerts are off for this phone');
            }
        } catch {
            window.movoToast(Notification.permission === 'denied' ? 'Notifications are blocked. Allow them for MOVO in the phone\'s settings.' : 'Could not change alerts. Check your connection and try again.', 'danger');
        }
        (on || off).disabled = false;
        showPush();
    });
}
