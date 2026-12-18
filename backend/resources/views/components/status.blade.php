{{-- tone: neutral | primary | success | warning | danger | info. Always pass a label; the icon is decorative. --}}
@props(['tone' => 'neutral', 'icon' => null])
<span {{ $attributes->class(['status', 'status-'.$tone => $tone !== 'neutral']) }}>
    @if ($icon)<x-icon :name="$icon" size="14" />@endif<span>{{ $slot }}</span>
</span>
