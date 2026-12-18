{{-- Lucide icon, decorative by default. Give the parent control the accessible name. --}}
@props(['name', 'size' => 16])
{{ svg('lucide-'.$name, trim('icon '.$attributes->get('class')), [
    'width' => $size,
    'height' => $size,
    'aria-hidden' => 'true',
    'focusable' => 'false',
]) }}
