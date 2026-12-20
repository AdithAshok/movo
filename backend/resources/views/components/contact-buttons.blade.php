{{-- Call and WhatsApp buttons for a stored (+91…) phone number. who: whom the buttons reach, for screen readers. --}}
@props(['phone', 'who' => 'customer', 'size' => 'sm'])
<x-button :size="$size" variant="secondary" icon="phone" :href="'tel:'.$phone" :aria-label="'Call the '.$who">Call</x-button>
<x-button :size="$size" variant="secondary" icon="message-circle" :href="'https://wa.me/'.ltrim($phone, '+')" target="_blank" rel="noopener" :aria-label="'WhatsApp the '.$who">WhatsApp</x-button>
