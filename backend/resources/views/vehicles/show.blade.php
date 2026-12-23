@php
    use App\Support\Money;
    $status = $vehicle->status();
    $details = [
        'Type' => $vehicle->category->label(),
        'Seats' => $vehicle->seating_capacity.' passengers + driver',
        'Fuel' => $vehicle->fuel_type->label().($vehicle->is_ac ? ', air-conditioned' : ', non-AC'),
        'Year' => $vehicle->manufacture_year,
        'Colour' => $vehicle->color,
        'Ownership' => $vehicle->ownership_type->label(),
        'Branch' => $vehicle->branch->name ?? 'All branches',
        'Purchase date' => $vehicle->purchase_date?->format('d M Y'),
        'Purchase price' => $vehicle->purchase_price_minor === null ? null : Money::format($vehicle->purchase_price_minor),
        'Chassis number' => $vehicle->chassis_no,
        'Engine number' => $vehicle->engine_no,
    ];
    $room = \App\Domain\Fleet\Models\Vehicle::MAX_PHOTOS - $vehicle->photos->count();
@endphp

<x-layouts::app :title="$vehicle->displayRegistration()">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $vehicle->displayRegistration() }}</h1>
                <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
            </div>
            <p class="text-body-secondary mb-0 mt-1">{{ $vehicle->title() }}</p>
        </div>
        @can('vehicles.manage')
            <div class="d-flex flex-wrap gap-2">
                <x-button variant="secondary" icon="pencil" :href="route('vehicles.edit', $vehicle)">Edit</x-button>
                @if ($vehicle->archived_at)
                    <form method="POST" action="{{ route('vehicles.restore', $vehicle) }}">@csrf<x-button type="submit" variant="secondary" icon="archive-restore">Restore</x-button></form>
                @else
                    <x-button variant="ghost" icon="archive" data-bs-toggle="modal" data-bs-target="#archive">Archive</x-button>
                @endif
            </div>
        @endcan
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($vehicle->archived_at)
        <div class="alert alert-warning" role="status">Archived on {{ $vehicle->archived_at->timezone(app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone)->format('d M Y') }}. It does not appear in lists.</div>
    @endif

    <ul class="nav nav-tabs mb-4" role="tablist">
        <li class="nav-item" role="presentation"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-overview" type="button" role="tab" aria-controls="tab-overview" aria-selected="true">Overview</button></li>
        @can('documents.view')
            <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-documents" type="button" role="tab" aria-controls="tab-documents" aria-selected="false">Documents</button></li>
        @endcan
        @can('activity.view')
            <li class="nav-item" role="presentation"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-activity" type="button" role="tab" aria-controls="tab-activity" aria-selected="false">Activity</button></li>
        @endcan
    </ul>

    <div class="tab-content">
        <div class="tab-pane show active" id="tab-overview" role="tabpanel" tabindex="0">
            <div class="row g-4">
                <div class="col-lg-7">
                    @php
                        $tz = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
                        $sources = ['duty_start' => 'trip start', 'duty_end' => 'trip end', 'manual' => 'updated by hand', 'service' => 'service'];
                    @endphp
                    <x-card title="Odometer" class="mb-4" id="odometer">
                        @if ($currentKm !== null)
                            <p class="fs-3 fw-semibold num mb-0">{{ number_format($currentKm) }} km</p>
                            <p class="small text-body-secondary mb-0">
                                Last reading {{ number_format($lastReading->reading_km) }} km on {{ $lastReading->read_at->copy()->timezone($tz)->format('d M Y, H:i') }} ({{ $sources[$lastReading->source] ?? $lastReading->source }}){{ $currentKm > $lastReading->reading_km ? ', plus '.number_format($currentKm - $lastReading->reading_km).' km the GPS counted since' : '' }}.
                            </p>
                        @else
                            <p class="text-body-secondary mb-0">No reading yet. Trips, services and an update here record one.</p>
                        @endif
                        @can('vehicles.manage')
                            <details class="m-fold mt-3" @if ($errors->hasAny(['reading_km', 'read_at', 'photo'])) open @endif>
                                <summary>Update odometer</summary>
                                <div class="m-fold-body">
                                    <form method="POST" action="{{ route('vehicles.odometer', $vehicle) }}" enctype="multipart/form-data" novalidate>
                                        @csrf
                                        <div class="row g-2">
                                            <div class="col-sm-6"><x-input name="reading_km" label="Odometer now (km)" inputmode="numeric" class="num" required :value="old('reading_km', $currentKm)" /></div>
                                            <div class="col-sm-6"><x-input name="read_at" label="Read at" type="datetime-local" required :value="old('read_at', now($tz)->format('Y-m-d\TH:i'))" :max="now($tz)->format('Y-m-d\TH:i')" /></div>
                                        </div>
                                        <x-input name="photo" label="Photo of the odometer" type="file" accept="image/*" help="Optional." />
                                        <x-button type="submit" icon="gauge">Save reading</x-button>
                                    </form>
                                </div>
                            </details>
                        @endcan
                    </x-card>
                    <x-card title="Details">
                        <dl class="row mb-0">
                            @foreach ($details as $label => $value)
                                <dt class="col-sm-4 fw-medium text-body-secondary">{{ $label }}</dt>
                                <dd class="col-sm-8">{{ $value ?? '—' }}</dd>
                            @endforeach
                        </dl>
                        @if ($vehicle->notes)
                            <hr>
                            <p class="mb-0" style="white-space: pre-line">{{ $vehicle->notes }}</p>
                        @endif
                    </x-card>
                    @can('money.view')
                        @php
                            [$fyFrom, $fyTo] = \App\Domain\Reports\Finance::financialYear();
                            $fy = \App\Domain\Reports\Finance::byVehicle($fyFrom, $fyTo)->get($vehicle->id);
                        @endphp
                        @if ($fy)
                            <x-card title="This financial year" class="mt-4">
                                <dl class="row mb-0">
                                    <dt class="col-6 fw-medium text-body-secondary">Income</dt><dd class="col-6 text-end num">{{ \App\Support\Money::format($fy['income']) }}</dd>
                                    <dt class="col-6 fw-medium text-body-secondary">Costs</dt><dd class="col-6 text-end num">{{ \App\Support\Money::format($fy['costs']) }}</dd>
                                    <dt class="col-6 fw-semibold">Profit</dt><dd @class(['col-6 text-end num fw-semibold', 'text-danger-emphasis' => $fy['profit'] < 0])>{{ \App\Support\Money::format($fy['profit']) }}</dd>
                                    <dt class="col-6 fw-medium text-body-secondary">Km driven</dt><dd class="col-6 text-end num mb-0">{{ number_format($fy['km']) }}@if ($fy['per_km'] !== null) · {{ \App\Support\Money::format($fy['per_km']) }}/km @endif</dd>
                                </dl>
                                <a href="{{ route('money.profit', ['period' => 'fy']) }}" class="small d-inline-block mt-2">Profit report</a>
                            </x-card>
                        @endif
                        @include('vehicles._finance')
                    @endcan
                    @can('maintenance.view')
                        @php
                            $service = \App\Domain\Maintenance\Maintenance::dueList(app(\App\Domain\Tenancy\CurrentOrganization::class)->today(), $vehicle->id);
                            $lastJob = $vehicle->maintenanceJobs()->first();
                        @endphp
                        <x-card title="Maintenance" class="mt-4" flush>
                            @if ($service->isEmpty())
                                <p class="text-body-secondary px-3 pt-3">No service schedule yet.</p>
                            @else
                                <ul class="list-group list-group-flush">
                                    @foreach ($service as $row)
                                        <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                                            <span>{{ $row['schedule']->label }}<div class="small text-body-secondary">{{ $row['status']['text'] }}</div></span>
                                            @include('maintenance._status', ['state' => $row['status']['state']])
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="px-3 py-3 border-top">
                                @if ($lastJob)<p class="small text-body-secondary">Last visit {{ $lastJob->started_on->format('d M Y') }}@if ($lastJob->garage) at {{ $lastJob->garage }}@endif{{ $lastJob->finished_on ? '' : ' (still in the garage)' }}.</p>@endif
                                @can('maintenance.manage')
                                    <div class="d-flex flex-wrap gap-2">
                                        <x-button size="sm" icon="wrench" :href="route('maintenance.create', $vehicle)">Record service</x-button>
                                        <x-button size="sm" variant="secondary" icon="list-plus" :href="route('maintenance.schedules', $vehicle)">{{ $service->isEmpty() ? 'Set up schedule' : 'Edit schedule' }}</x-button>
                                    </div>
                                @endcan
                                <a href="{{ route('maintenance.index') }}" class="small d-inline-block mt-2">All maintenance</a>
                            </div>
                        </x-card>
                    @endcan
                </div>

                <div class="col-lg-5">
                    @can('gps.view')
                        @if ($vehicle->gpsTracker?->is_active)
                            @php
                                $position = \App\Domain\Telemetry\Gps::latest([$vehicle->id])->get($vehicle->id);
                                [$gpsLabel, $gpsTone, $gpsIcon] = \App\Domain\Telemetry\Gps::STATES[\App\Domain\Telemetry\Gps::state($position)];
                            @endphp
                            <x-card title="GPS" class="mb-4">
                                <x-status :tone="$gpsTone" :icon="$gpsIcon">{{ $gpsLabel }}</x-status>
                                @if ($position)
                                    <p class="small text-body-secondary mt-2 mb-2">Last position {{ $position->fixed_at->diffForHumans() }} · {{ $position->speed_kmh }} km/h</p>
                                @endif
                                <a href="{{ route('gps.index', ['vehicle' => $vehicle->id]) }}" class="small">See on the live map</a> · <a href="{{ route('gps.history', $vehicle) }}" class="small">Route history</a>
                            </x-card>
                        @endif
                    @endcan
                    <x-card title="Photos">
                        @if ($vehicle->photos->isEmpty())
                            <p class="text-body-secondary">No photos yet.</p>
                        @else
                            <div class="row g-2 mb-3">
                                @foreach ($vehicle->photos as $photo)
                                    <div class="col-6">
                                        <a href="{{ route('vehicles.photos.show', [$vehicle, $photo]) }}" target="_blank" rel="noopener">
                                            <img src="{{ route('vehicles.photos.show', [$vehicle, $photo]) }}" alt="Photo {{ $loop->iteration }} of {{ $vehicle->displayRegistration() }}"
                                                 class="img-fluid rounded border w-100" style="aspect-ratio: 4 / 3; object-fit: cover" loading="lazy">
                                        </a>
                                        @can('vehicles.manage')
                                            <form method="POST" action="{{ route('vehicles.photos.destroy', [$vehicle, $photo]) }}" class="mt-1">
                                                @csrf
                                                @method('DELETE')
                                                <x-button type="submit" variant="ghost" size="sm" icon="trash-2">Remove<span class="visually-hidden"> photo {{ $loop->iteration }}</span></x-button>
                                            </form>
                                        @endcan
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        @can('vehicles.manage')
                            @if ($room > 0)
                                <form method="POST" action="{{ route('vehicles.photos.store', $vehicle) }}" enctype="multipart/form-data">
                                    @csrf
                                    <label for="photos" class="form-label">Add photos</label>
                                    <input type="file" id="photos" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple
                                           @class(['form-control', 'is-invalid' => $errors->has('photos') || $errors->has('photos.*')]) aria-describedby="photos-help">
                                    @if ($errors->has('photos') || $errors->has('photos.*'))
                                        <div class="invalid-feedback">{{ $errors->first('photos') ?: $errors->first('photos.*') }}</div>
                                    @endif
                                    <div id="photos-help" class="form-text mb-2">Up to {{ $room }} more. Photos are resized and their location data removed.</div>
                                    <x-button type="submit" variant="secondary" icon="upload">Upload</x-button>
                                </form>
                            @else
                                <p class="small text-body-secondary mb-0">This vehicle has the maximum of {{ \App\Domain\Fleet\Models\Vehicle::MAX_PHOTOS }} photos.</p>
                            @endif
                        @endcan
                    </x-card>
                </div>
            </div>
        </div>

        @can('documents.view')
            <div class="tab-pane" id="tab-documents" role="tabpanel" tabindex="0">
                @include('documents._owner-list', ['owner' => $vehicle])
            </div>
        @endcan

        @can('activity.view')
            <div class="tab-pane" id="tab-activity" role="tabpanel" tabindex="0">
                <x-card><x-audit-trail :subject="$vehicle" /></x-card>
            </div>
        @endcan
    </div>

    @can('vehicles.manage')
        @unless ($vehicle->archived_at)
            <x-modal id="archive" :title="'Archive '.$vehicle->displayRegistration().'?'">
                It disappears from lists but its details, photos and history are kept. You can restore it at any time.
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Keep</x-button>
                    <form method="POST" action="{{ route('vehicles.archive', $vehicle) }}">@csrf<x-button type="submit" variant="danger">Archive</x-button></form>
                </x-slot:footer>
            </x-modal>
        @endunless
    @endcan
</x-layouts::app>
