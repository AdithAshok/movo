@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.partials.head', ['title' => $title])
</head>
<body>
    <main id="main" class="min-vh-100 d-flex flex-column align-items-center justify-content-center p-3">
        <a href="/" class="mb-4" aria-label="MOVO home"><x-logo height="28" /></a>
        <div class="card w-100" style="max-width: 400px">
            <div class="card-body p-4">
                {{ $slot }}
            </div>
        </div>
    </main>
    <div id="toasts" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
</body>
</html>
