@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    @include('layouts.partials.head', ['title' => $title])
</head>
<body>
    <a href="#main" class="visually-hidden-focusable btn btn-primary position-absolute top-0 start-0 m-2" style="z-index: 1100">Skip to content</a>

    <div class="app">
        <aside class="app-sidebar">
            <div class="offcanvas-lg offcanvas-start sidebar-inner" tabindex="-1" id="sidebar" aria-label="Navigation">
                <div class="sidebar-brand">
                    <a href="{{ route('dashboard') }}" class="sidebar-full" aria-label="MOVO home"><x-logo height="20" /></a>
                    <a href="{{ route('dashboard') }}" class="sidebar-mark" aria-label="MOVO home"><x-logo mark height="24" /></a>
                    <button type="button" class="btn-close d-lg-none ms-auto" data-bs-dismiss="offcanvas" data-bs-target="#sidebar" aria-label="Close navigation"></button>
                </div>
                @include('layouts.partials.sidebar')
            </div>
        </aside>

        <div class="app-main">
            <header class="app-header">
                <button type="button" class="btn btn-ghost btn-icon sidebar-open-btn" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar" aria-label="Open navigation">
                    <x-icon name="menu" size="20" />
                </button>
                <button type="button" class="btn btn-ghost btn-icon sidebar-collapse-btn" data-sidebar-collapse aria-controls="sidebar" aria-expanded="true" aria-label="Collapse navigation" title="Collapse navigation">
                    <x-icon name="panel-left" size="20" />
                </button>
                @auth
                    @include('layouts.partials.organization-switcher')
                @endauth
                {{ $header ?? '' }}
                <div class="ms-auto d-flex align-items-center gap-1">
                    <div class="d-none d-lg-block">@include('layouts.partials.theme-toggle')</div>
                    {{ $headerEnd ?? '' }}
                    @auth
                        @include('layouts.partials.notifications')
                        @include('layouts.partials.user-menu')
                    @endauth
                </div>
            </header>

            <main id="main" class="app-content" tabindex="-1">
                {{ $slot }}
            </main>
        </div>
    </div>

    @auth
        @include('layouts.partials.tabbar')
    @endauth

    <div id="toasts" class="toast-container position-fixed bottom-0 end-0 p-3"></div>
</body>
</html>
