{{-- One sentence of explanation in the slot, one primary action in $action. --}}
@props(['title', 'icon' => 'inbox'])
<div {{ $attributes->class('empty-state') }}>
    <x-icon :name="$icon" size="32" />
    <h2>{{ $title }}</h2>
    <p @class(['mb-0' => ! isset($action), 'mb-3' => isset($action)])>{{ $slot }}</p>
    {{ $action ?? '' }}
</div>
