{{-- Top-of-form summary for long forms; each item links to its field (field id = field name). --}}
@props(['bag' => null])
@php $bag ??= $errors; @endphp
@if ($bag->any())
    <div {{ $attributes->class('alert alert-danger') }} role="alert" tabindex="-1">
        <p class="fw-semibold mb-1">{{ trans_choice('Fix :count problem before saving.|Fix :count problems before saving.', $bag->count()) }}</p>
        <ul class="mb-0 d-grid gap-1">
            @foreach ($bag->keys() as $field)
                <li><a href="#{{ $field }}" class="alert-link d-inline-block py-1">{{ $bag->first($field) }}</a></li>
            @endforeach
        </ul>
    </div>
@endif
