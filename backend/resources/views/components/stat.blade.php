{{-- A figure that opens the matching filtered list. tone: neutral, or danger / warning / success when it needs attention.
     display: text to show instead of the number (e.g. a formatted amount); value still decides the emphasis. --}}
@props(['label', 'value', 'href' => null, 'tone' => 'neutral', 'icon' => null, 'display' => null])
@php $emphasis = $value != 0 && $tone !== 'neutral'; @endphp
<a @if ($href) href="{{ $href }}" @endif {{ $attributes->class('card text-reset text-decoration-none h-100 stat') }}>
    <div class="card-body py-3">
        <div class="small text-body-secondary d-flex align-items-center gap-1">
            @if ($icon)<x-icon :name="$icon" @class(["text-{$tone}-emphasis" => $emphasis]) />@endif {{ $label }}
        </div>
        <div @class(['fs-3 fw-semibold num text-start lh-sm mt-1', "text-{$tone}-emphasis" => $emphasis])>{{ $display ?? \Illuminate\Support\Number::format($value, locale: 'en_IN') }}</div>
    </div>
</a>
