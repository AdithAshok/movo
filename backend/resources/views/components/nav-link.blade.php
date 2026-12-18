{{-- active: route-name pattern(s), separated by |, that mark this link current (default: the route itself). --}}
@props(['route', 'icon', 'active' => null])
@php $isActive = request()->routeIs(...explode('|', $active ?? $route)); @endphp
<a href="{{ route($route) }}" @class(['nav-link', 'active' => $isActive]) @if ($isActive) aria-current="page" @endif title="{{ trim(strip_tags($slot)) }}">
    <x-icon :name="$icon" size="20" />
    <span class="nav-label">{{ $slot }}</span>
</a>
