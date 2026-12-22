{{-- "Our hotels and restaurants" on a trip. Needs $partners (Partner collection); optional $title, $empty, $addPlace. --}}
@if ($partners->isNotEmpty() || isset($empty))
    <section class="my-4" aria-labelledby="partners-near-title">
        <div class="d-flex justify-content-between align-items-baseline gap-2">
            <h2 id="partners-near-title" class="m-h2 mt-0">{{ $title ?? 'Our hotels and restaurants on this trip' }}</h2>
            @can('parties.view')<a href="{{ route('partners.index') }}" class="small">All</a>@endcan
        </div>
        @if ($partners->isEmpty())
            <p class="m-free">{{ $empty }}
                @can('parties.manage') <a href="{{ route('partners.create', ['place' => $addPlace ?? null]) }}">Add one</a>.@endcan</p>
        @else
            @php $hidden = $partners->count() > 4; @endphp
            <ul class="m-cards">
                @foreach ($partners->take(4) as $partner)@include('partners._card')@endforeach
            </ul>
            @if ($hidden)
                <details class="mt-2">
                    <summary class="small fw-medium">{{ $partners->count() - 4 }} more</summary>
                    <ul class="m-cards mt-2">@foreach ($partners->slice(4) as $partner)@include('partners._card')@endforeach</ul>
                </details>
            @endif
        @endif
    </section>
@endif
