{{-- Documents tab of a vehicle or driver page. $owner is the Vehicle or Driver. --}}
@php
    $documents = $owner->documents()->get()->sortBy(fn ($d) => array_search($d->type, array_keys(\App\Domain\Documents\Documents::typesFor($owner->getMorphClass())), true));
    $available = collect(\App\Domain\Documents\Documents::typesFor($owner->getMorphClass()))->except($documents->pluck('type'));
@endphp

<x-card flush>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead><tr><th scope="col">Document</th><th scope="col">Number</th><th scope="col">Valid until</th><th scope="col">Status</th><th scope="col">Copy</th></tr></thead>
            <tbody>
                @foreach ($documents as $document)
                    @php $status = $document->status(); @endphp
                    <tr>
                        <td><a href="{{ route('documents.show', $document) }}" class="fw-medium">{{ $document->label() }}</a></td>
                        <td class="font-monospace small">{{ $document->number ?? '—' }}</td>
                        <td class="text-nowrap">{{ $document->definition()['expires'] ? ($document->expires_on?->format('d M Y') ?? '—') : 'No expiry' }}</td>
                        <td><x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status></td>
                        <td class="small">
                            @if (! $document->hasCopy())
                                <span class="text-body-secondary">Not uploaded</span>
                            @elseif ($document->verified_at)
                                <x-status tone="success" icon="circle-check">Verified</x-status>
                            @else
                                <x-status icon="info">Unverified</x-status>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-card>

@can('documents.manage')
    @if ($available->isNotEmpty())
        <form method="POST" action="{{ route('documents.store') }}" class="d-flex flex-wrap align-items-end gap-2 mt-3">
            @csrf
            <input type="hidden" name="documentable_type" value="{{ $owner->getMorphClass() }}">
            <input type="hidden" name="documentable_id" value="{{ $owner->getKey() }}">
            <div>
                <label for="add-document-type" class="form-label small mb-1">Add another document</label>
                <select id="add-document-type" name="type" class="form-select">
                    @foreach ($available as $type => $definition)<option value="{{ $type }}">{{ $definition['label'] }}</option>@endforeach
                </select>
            </div>
            <x-button type="submit" variant="secondary" icon="plus">Add</x-button>
        </form>
    @endif
@endcan
