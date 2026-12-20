@php
    use App\Support\Money;
    $licence = $driver->licenceStatus();
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today();
    $daysLeft = $driver->licence_expiry ? (int) $today->diffInDays(\Carbon\CarbonImmutable::parse($driver->licence_expiry->toDateString(), $today->timezone), false) : null;
    $personal = [
        'Mobile' => \App\Domain\Identity\Phone::display($driver->phone),
        'Date of birth' => $driver->date_of_birth?->format('d M Y'),
        'Address' => $driver->address,
        'Emergency contact' => trim(($driver->emergency_contact_name ?? '').' '.($driver->emergency_contact_phone ?? '')) ?: null,
        'Joined' => $driver->joining_date?->format('d M Y'),
        'Branch' => $driver->branch->name ?? 'All branches',
    ];
    $pay = [
        'Paid' => $driver->pay_type?->label(),
        'Pay rate' => $driver->pay_rate_minor === null ? null : Money::format($driver->pay_rate_minor),
        'Daily allowance (bata)' => $driver->daily_allowance_minor === null ? null : Money::format($driver->daily_allowance_minor),
    ];
@endphp

<x-layouts::app :title="$driver->name">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $driver->name }}</h1>
                @if ($driver->archived_at)
                    <x-status icon="archive">Archived</x-status>
                @else
                    <x-status :tone="$driver->status->tone()" :icon="$driver->status->icon()">{{ $driver->status->label() }}</x-status>
                @endif
            </div>
            <p class="text-body-secondary mb-0 mt-1">{{ \App\Domain\Identity\Phone::display($driver->phone) }}@if ($driver->isOutside()) · {{ $driver->operator_name }}'s driver, recorded for hire-out trips @endif</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @can('money.view')
                <x-button variant="secondary" icon="hand-coins" :href="route('money.drivers.show', $driver)">Account</x-button>
            @endcan
            @can('drivers.manage')
                <x-button variant="secondary" icon="pencil" :href="route('drivers.edit', $driver)">Edit</x-button>
                @if ($driver->archived_at)
                    <form method="POST" action="{{ route('drivers.restore', $driver) }}">@csrf<x-button type="submit" variant="secondary" icon="archive-restore">Restore</x-button></form>
                @else
                    <x-button variant="ghost" icon="archive" data-bs-toggle="modal" data-bs-target="#archive">Archive</x-button>
                @endif
            @endcan
        </div>
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @include('partials.invite-link')
    @if ($errors->has('invite'))<div class="alert alert-danger" role="alert">{{ $errors->first('invite') }}</div>@endif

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
                    <x-card title="Personal details" class="mb-4">
                        <dl class="row mb-0">
                            @foreach ($personal as $label => $value)
                                <dt class="col-sm-4 fw-medium text-body-secondary">{{ $label }}</dt>
                                <dd class="col-sm-8" style="white-space: pre-line">{{ $value ?? '—' }}</dd>
                            @endforeach
                        </dl>
                    </x-card>
                    <x-card title="Pay">
                        <dl class="row mb-0">
                            @foreach ($pay as $label => $value)
                                <dt class="col-sm-4 fw-medium text-body-secondary">{{ $label }}</dt>
                                <dd class="col-sm-8">{{ $value ?? '—' }}</dd>
                            @endforeach
                        </dl>
                        @if ($driver->notes)<hr><p class="mb-0" style="white-space: pre-line">{{ $driver->notes }}</p>@endif
                    </x-card>
                </div>

                <div class="col-lg-5">
                    <x-card title="Driving licence" class="mb-4">
                        <x-slot:actions><x-status :tone="$licence->tone()" :icon="$licence->icon()">{{ $licence->label() }}</x-status></x-slot:actions>
                        <dl class="row mb-0">
                            <dt class="col-sm-5 fw-medium text-body-secondary">Number</dt><dd class="col-sm-7 font-monospace">{{ $driver->licence_no ?? '—' }}</dd>
                            <dt class="col-sm-5 fw-medium text-body-secondary">Vehicle classes</dt><dd class="col-sm-7">{{ $driver->licence_class ?? '—' }}</dd>
                            <dt class="col-sm-5 fw-medium text-body-secondary">Valid until</dt>
                            <dd class="col-sm-7">
                                {{ $driver->licence_expiry?->format('d M Y') ?? '—' }}
                                @if ($daysLeft !== null)
                                    <div class="small text-body-secondary">{{ $daysLeft >= 0 ? "{$daysLeft} days left" : abs($daysLeft).' days ago' }}</div>
                                @endif
                            </dd>
                        </dl>
                    </x-card>

                    <x-card title="MOVO app">
                        @if ($driver->user)
                            <p class="mb-0"><x-status tone="success" icon="circle-check">Has access</x-status> Signs in as {{ $driver->user->phone ?? $driver->user->email }}.</p>
                        @else
                            <p class="text-body-secondary">{{ $pendingInvitation ? 'An invitation is waiting to be accepted.' : 'No app access yet.' }} With access, {{ $driver->name }} will see assigned trips and record expenses from their phone.</p>
                            @can('drivers.manage')
                                @can('users.manage')
                                    <form method="POST" action="{{ route('drivers.invite', $driver) }}">
                                        @csrf
                                        <x-button type="submit" variant="secondary" icon="smartphone">{{ $pendingInvitation ? 'Create a new link' : 'Give app access' }}</x-button>
                                    </form>
                                @endcan
                            @endcan
                        @endif
                    </x-card>
                </div>
            </div>
        </div>

        @can('documents.view')
            <div class="tab-pane" id="tab-documents" role="tabpanel" tabindex="0">
                @include('documents._owner-list', ['owner' => $driver])
            </div>
        @endcan

        @can('activity.view')
            <div class="tab-pane" id="tab-activity" role="tabpanel" tabindex="0">
                <x-card><x-audit-trail :subject="$driver" /></x-card>
            </div>
        @endcan
    </div>

    @can('drivers.manage')
        @unless ($driver->archived_at)
            <x-modal id="archive" :title="'Archive '.$driver->name.'?'">
                They disappear from lists but their details and history are kept. You can restore them at any time.
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Keep</x-button>
                    <form method="POST" action="{{ route('drivers.archive', $driver) }}">@csrf<x-button type="submit" variant="danger">Archive</x-button></form>
                </x-slot:footer>
            </x-modal>
        @endunless
    @endcan
</x-layouts::app>
