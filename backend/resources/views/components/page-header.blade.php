@props(['title'])
<div class="page-header">
    <div>
        <h1>{{ $title }}</h1>
        @isset($description)<p class="text-body-secondary mb-0 mt-1">{{ $description }}</p>@endisset
    </div>
    @isset($actions)<div class="d-flex flex-wrap gap-2">{{ $actions }}</div>@endisset
</div>
