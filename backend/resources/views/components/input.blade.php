{{--
    Labelled form control with help text and inline error.
    type: any <input> type, or "select" (options in the slot) / "textarea".
    prefix: e.g. "₹" for money. error: overrides the validation error for this field.
--}}
@props(['name', 'label', 'type' => 'text', 'id' => null, 'help' => null, 'error' => null, 'prefix' => null])
@php
    $id ??= $name;
    $error ??= $errors->first($name);
    $describedBy = trim(($help ? "{$id}-help " : '').($error ? "{$id}-error" : ''));
    $control = $attributes->except('value')->merge([
        'id' => $id,
        'name' => $name,
        'aria-describedby' => $describedBy ?: null,
        'aria-invalid' => $error ? 'true' : null,
    ])->class([$type === 'select' ? 'form-select' : 'form-control', 'is-invalid' => $error]);
    $value = $type === 'password' ? null : old($name, $attributes->get('value'));
@endphp
<div class="mb-3">
    <label for="{{ $id }}" class="form-label">
        {{ $label }}@if ($attributes->has('required'))<span class="text-danger-emphasis" aria-hidden="true"> *</span>@endif
    </label>
    @if ($prefix)<div @class(['input-group', 'has-validation' => $error])><span class="input-group-text">{{ $prefix }}</span>@endif
    @if ($type === 'select')
        <select {{ $control }}>{{ $slot }}</select>
    @elseif ($type === 'textarea')
        <textarea {{ $control->merge(['rows' => 3]) }}>{{ $value }}</textarea>
    @else
        <input type="{{ $type }}" {{ $control }} @if ($value !== null) value="{{ $value }}" @endif>
    @endif
    @if ($error)<div id="{{ $id }}-error" class="invalid-feedback">{{ $error }}</div>@endif
    @if ($prefix)</div>@endif
    @if ($help)<div id="{{ $id }}-help" class="form-text">{{ $help }}</div>@endif
</div>
