{{-- Theme-aware "Route M" logo. Geometry must match brand/build.py. --}}
@props(['mark' => false, 'height' => 24])
<span {{ $attributes->class('logo') }}>
    <svg viewBox="0 0 {{ $mark ? 24 : 108 }} 24" width="{{ $mark ? $height : round($height * 108 / 24) }}" height="{{ $height }}" role="img" aria-label="MOVO">
        <path d="M4 18.5V4.5L12 12.5L20 4.5V15.5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
        <circle cx="4" cy="18.5" r="3" class="logo-node-fill" />
        <circle cx="20" cy="18.5" r="2.25" fill="none" stroke-width="1.5" class="logo-node-stroke" />
        @unless ($mark)
            <g fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                <path d="M32.25 18.5V4.5L39.25 11.5L46.25 4.5V18.5" />
                <circle cx="59.25" cy="11.5" r="7" />
                <path d="M72.25 4.5L78.75 18.5L85.25 4.5" />
                <circle cx="98.25" cy="11.5" r="7" />
            </g>
        @endunless
    </svg>
</span>
