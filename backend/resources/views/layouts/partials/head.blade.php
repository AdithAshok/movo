<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="{{ csrf_token() }}">
<title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
<link rel="icon" href="/favicon.ico" sizes="32x32">
<link rel="icon" href="/favicon.svg" type="image/svg+xml">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#0B1230">
@if (config('services.webpush.public_key'))
    <meta name="vapid-key" content="{{ config('services.webpush.public_key') }}">
@endif
@if (config('services.google_maps.browser_key'))
    <meta name="google-maps-key" content="{{ config('services.google_maps.browser_key') }}">
    <meta name="google-maps-map-id" content="{{ config('services.google_maps.map_id') }}">
@endif
{{-- Set theme and sidebar state before first paint (no flash). Same keys as resources/js/app.js. --}}
<script>
    (() => {
        try {
            const t = localStorage.getItem('movo-theme') || 'system';
            const dark = t === 'dark' || (t === 'system' && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.bsTheme = dark ? 'dark' : 'light';
            if (localStorage.getItem('movo-sidebar') === 'collapsed') document.documentElement.classList.add('sidebar-collapsed');
            // Inside the installed app (the Android app, or "Add to home screen"): no pinch zoom, like a native app.
            // Android's own text-size setting still applies. sessionStorage, not localStorage: Chrome tabs share it.
            if (matchMedia('(display-mode: standalone)').matches || document.referrer.startsWith('android-app://')) sessionStorage.setItem('movo-app', '1');
            if (sessionStorage.getItem('movo-app')) {
                document.documentElement.classList.add('in-app');
                document.querySelector('meta[name=viewport]').content = 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover';
            }
        } catch (e) {}
    })();
</script>
@vite(['resources/scss/app.scss', 'resources/js/app.js'])
