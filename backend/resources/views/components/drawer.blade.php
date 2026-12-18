{{-- Side panel for quick view/edit. Open with data-bs-toggle="offcanvas" data-bs-target="#{id}". --}}
@props(['id', 'title'])
<div class="offcanvas offcanvas-end" tabindex="-1" id="{{ $id }}" aria-labelledby="{{ $id }}-title">
    <div class="offcanvas-header border-bottom">
        <h2 class="offcanvas-title h4" id="{{ $id }}-title">{{ $title }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body">{{ $slot }}</div>
    @isset($footer)<div class="border-top p-3 d-flex justify-content-end gap-2">{{ $footer }}</div>@endisset
</div>
