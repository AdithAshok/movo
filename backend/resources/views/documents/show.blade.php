@php
    use App\Domain\Documents\Http\DocumentController;
    use App\Support\Money;
    $definition = $document->definition();
    $status = $document->status();
    $owner = $document->documentable;
    $ownerName = $owner instanceof \App\Domain\Fleet\Models\Vehicle ? $owner->displayRegistration() : ($owner->name ?? '');
    $fromDriver = $definition['from_driver'] ?? false;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
@endphp

<x-layouts::app :title="$document->label().' · '.$ownerName">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $document->label() }}</h1>
                <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
            </div>
            <p class="text-body-secondary mb-0 mt-1">For <a href="{{ DocumentController::ownerUrl($owner) }}">{{ $ownerName }}</a></p>
        </div>
        @if ($document->currentVersion)
            <x-button variant="secondary" icon="file-text" :href="route('documents.file', [$document, $document->current_version_id])" target="_blank" rel="noopener">Open current copy</x-button>
        @endif
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if (! empty($definition['hint']))<div class="alert alert-info" role="note">{{ $definition['hint'] }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-6">
            <x-card title="Details" class="mb-4">
                <dl class="row mb-0">
                    <dt class="col-sm-5 fw-medium text-body-secondary">Number</dt><dd class="col-sm-7 font-monospace">{{ $document->number ?? '—' }}</dd>
                    <dt class="col-sm-5 fw-medium text-body-secondary">Issued on</dt><dd class="col-sm-7">{{ $document->issued_on?->format('d M Y') ?? '—' }}</dd>
                    @if ($definition['expires'])
                        <dt class="col-sm-5 fw-medium text-body-secondary">Valid until</dt><dd class="col-sm-7">{{ $document->expires_on?->format('d M Y') ?? '—' }}</dd>
                    @endif
                    @if ($definition['amount'] ?? false)
                        <dt class="col-sm-5 fw-medium text-body-secondary">Amount paid</dt><dd class="col-sm-7">{{ Money::format($document->amount_minor) }}</dd>
                    @endif
                    <dt class="col-sm-5 fw-medium text-body-secondary">Checked</dt>
                    <dd class="col-sm-7">
                        @if ($document->verified_at)
                            {{ $document->verifier->name ?? 'Someone' }}, {{ $document->verified_at->timezone($timezone)->format('d M Y') }}
                        @else
                            Not yet
                        @endif
                    </dd>
                </dl>
                @if ($document->notes)<hr><p class="mb-0" style="white-space: pre-line">{{ $document->notes }}</p>@endif
                @if ($fromDriver)
                    <p class="small text-body-secondary mt-3 mb-0">The licence number and expiry are edited on <a href="{{ DocumentController::ownerUrl($owner) }}">the driver's profile</a>.</p>
                @endif

                @can('documents.manage')
                    @if ($document->hasCopy())
                        <div class="mt-3">
                            @if ($document->verified_at)
                                <form method="POST" action="{{ route('documents.unverify', $document) }}">@csrf<x-button type="submit" variant="ghost" size="sm">Remove verification</x-button></form>
                            @else
                                <form method="POST" action="{{ route('documents.verify', $document) }}">@csrf<x-button type="submit" variant="secondary" size="sm" icon="circle-check">Mark as checked against the original</x-button></form>
                            @endif
                        </div>
                    @endif
                @endcan
            </x-card>

            <x-card title="Copies" flush>
                @if ($document->versions->isEmpty())
                    <p class="text-body-secondary p-3 mb-0">No copy uploaded yet.</p>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($document->versions as $version)
                            <li class="list-group-item d-flex flex-wrap justify-content-between gap-2">
                                <div>
                                    <a href="{{ route('documents.file', [$document, $version]) }}" target="_blank" rel="noopener" class="fw-medium">{{ $version->original_name }}</a>
                                    @if ($version->id === $document->current_version_id)<x-status tone="primary">Current</x-status>@endif
                                    <div class="small text-body-secondary">
                                        {{ $version->uploader->name ?? 'Someone' }}, {{ $version->created_at->timezone($timezone)->format('d M Y, H:i') }}
                                        @if ($version->expires_on) · valid until {{ $version->expires_on->format('d M Y') }}@endif
                                    </div>
                                </div>
                                <span class="small text-body-secondary num">{{ \Illuminate\Support\Number::fileSize($version->size) }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        @can('documents.manage')
            <div class="col-lg-6">
                <x-card :title="$document->hasCopy() ? 'Upload a renewed or corrected copy' : 'Upload a copy'" class="mb-4">
                    <form method="POST" action="{{ route('documents.upload', $document) }}" enctype="multipart/form-data" novalidate>
                        @csrf
                        <x-input name="file" label="File" type="file" accept="application/pdf,image/jpeg,image/png,image/webp" required help="PDF or photo, up to 10 MB. Photos lose their location data." />
                        @include('documents._details-fields')
                        <x-button type="submit" icon="upload">Upload</x-button>
                    </form>
                </x-card>

                <x-card title="Correct the details">
                    <form method="POST" action="{{ route('documents.update', $document) }}" novalidate>
                        @csrf
                        @method('PUT')
                        @include('documents._details-fields', ['prefix' => 'edit'])
                        <x-button type="submit" variant="secondary">Save details</x-button>
                    </form>
                    @unless ($definition['required'])
                        <hr>
                        <form method="POST" action="{{ route('documents.destroy', $document) }}" onsubmit="return confirm('Remove this document and all its copies?')">
                            @csrf
                            @method('DELETE')
                            <x-button type="submit" variant="ghost" size="sm" icon="trash-2" class="text-danger">Remove this document</x-button>
                        </form>
                    @endunless
                </x-card>
            </div>
        @endcan
    </div>

    @can('activity.view')
        <x-card title="History" class="mt-4"><x-audit-trail :subject="$document" /></x-card>
    @endcan
</x-layouts::app>
