{{-- variant: primary | secondary | ghost | danger. size: sm | lg. Icon-only buttons need aria-label. --}}
@props(['variant' => 'primary', 'size' => null, 'icon' => null, 'href' => null, 'type' => 'button'])
@php
    $classes = ['btn', 'btn-'.$variant, 'btn-'.$size => $size, 'btn-icon' => $slot->isEmpty()];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" />@endif{{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-icon :name="$icon" />@endif{{ $slot }}
    </button>
@endif
