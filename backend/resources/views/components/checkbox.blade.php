@props(['name', 'label', 'id' => null, 'switch' => false, 'help' => null])
@php $id ??= $name; @endphp
<div @class(['form-check', 'form-switch' => $switch, 'mb-3'])>
    <input type="checkbox" id="{{ $id }}" name="{{ $name }}" value="1" @if ($switch) role="switch" @endif
        @if ($help) aria-describedby="{{ $id }}-help" @endif {{ $attributes->class('form-check-input') }}>
    <label class="form-check-label" for="{{ $id }}">{{ $label }}</label>
    @if ($help)<div id="{{ $id }}-help" class="form-text mt-0">{{ $help }}</div>@endif
</div>
