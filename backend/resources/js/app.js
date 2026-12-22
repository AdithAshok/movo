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

// Shows public/offline.html instead of the browser's error when the phone has no internet.
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
