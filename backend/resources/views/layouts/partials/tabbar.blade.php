{{-- Phone tab bar (below lg). Drivers get their four tabs; the office gets its main pages and "More" opens the full menu. --}}
@php
    $user = auth()->user();
    $isDriver = ! $user->can('dashboard.view')
        && \App\Domain\People\Models\Driver::where('user_id', $user->id)->whereNull('archived_at')->exists();
    $tabs = $isDriver
        ? [
            ['my.duties', 'my.duties*', 'navigation', 'Duty'],
            ['bookings.create', 'bookings.create', 'circle-plus', 'Enquiry'],
            ['my.expenses', 'my.expenses', 'receipt', 'Expenses'],
            ['account.security', 'account.*', 'user', 'Me'],
        ]
        : array_values(array_filter([
            ['dashboard', 'dashboard', 'house', 'Today'],
            $user->can('duties.view') ? ['calendar', 'calendar', 'calendar', 'Calendar'] : null,
            $user->can('gps.view') ? ['gps.index', 'gps.index|gps.history', 'map-pin', 'Map'] : null,
            $user->can('bookings.view') ? ['bookings.index', 'bookings.index|bookings.show|bookings.edit|trips.*|duties.*', 'inbox', 'Bookings'] : ['bookings.create', 'bookings.create', 'circle-plus', 'Enquiry'],
        ]));
@endphp
<nav class="app-tabbar d-lg-none" aria-label="Tabs">
    @foreach ($tabs as [$route, $active, $icon, $label])
        @php $isActive = request()->routeIs(...explode('|', $active)); @endphp
        <a href="{{ route($route) }}" @class(['app-tab', 'active' => $isActive]) @if ($isActive) aria-current="page" @endif>
            <x-icon :name="$icon" size="22" />
            <span>{{ $label }}</span>
        </a>
    @endforeach
    @unless ($isDriver)
        <button type="button" class="app-tab" data-bs-toggle="offcanvas" data-bs-target="#sidebar" aria-controls="sidebar">
            <x-icon name="ellipsis" size="22" />
            <span>More</span>
        </button>
    @endunless
</nav>
