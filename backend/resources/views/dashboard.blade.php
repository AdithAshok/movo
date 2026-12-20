@php
    use App\Domain\Documents\Http\DocumentController;
    $user = auth()->user();
    $current = app(\App\Domain\Tenancy\CurrentOrganization::class);
    $overview = new \App\Domain\Reports\FleetOverview($current->today());
    $counts = $overview->counts();
    $attention = $user->can('documents.view') ? $overview->needsAttention() : collect();
    $vehicleList = fn (string $status) => route('vehicles.index', ['filters' => ['status' => $status]]);
    $documentList = fn (string $status) => route('documents.index', ['filters' => ['status' => $status]]);
    $ownerName = fn ($document) => $document->documentable instanceof \App\Domain\Fleet\Models\Vehicle
        ? $document->documentable->displayRegistration() : ($document->documentable->name ?? '');
@endphp

<x-layouts::app title="Dashboard">
    {{-- Phones open on the Today screen; the full dashboard follows under it. --}}
    <div class="d-lg-none mb-4">
        @include('partials.today')
        <h2 class="m-h2 mt-4">All figures</h2>
    </div>
    <div class="d-none d-lg-block">
        <x-page-header title="Dashboard">
            <x-slot:description>{{ $current->get()->name }} · {{ $current->today()->format('l, d M Y') }}</x-slot:description>
        </x-page-header>
    </div>

    @if ($counts['vehicles_total'] === 0 && $counts['drivers_active'] === 0)
        <x-card title="Get started">
            <p class="text-body-secondary">Four steps to put your business on MOVO:</p>
            <ol class="mb-0 d-grid gap-2">
                <li>@can('vehicles.manage')<a href="{{ route('vehicles.create') }}">Add your vehicles</a>@else Add your vehicles @endcan, with their registration and purchase details.</li>
                <li>@can('drivers.manage')<a href="{{ route('drivers.create') }}">Add your drivers</a>@else Add your drivers @endcan and their licence expiry dates.</li>
                <li>Upload each vehicle's RC, insurance, fitness, PUC and tax copies. MOVO reminds you before they expire.</li>
                <li>@can('users.manage')<a href="{{ route('team.index') }}">Invite your team</a>@else Invite your team @endcan, and give drivers the app.</li>
            </ol>
        </x-card>
    @else
        <div class="row g-3 mb-4">
            @can('vehicles.view')
                <div class="col-6 col-lg-3"><x-stat label="Vehicles available" :value="$counts['vehicles']['active'] - $counts['vehicles_on_trip']" :href="$vehicleList('active')" icon="circle-check" /></div>
                <div class="col-6 col-lg-3"><x-stat label="On trip" :value="$counts['vehicles_on_trip']" :href="route('calendar')" icon="navigation" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Vehicles inactive" :value="$counts['vehicles']['inactive']" :href="$vehicleList('inactive')" icon="pause" /></div>
            @endcan
            @can('expenses.approve')
                <div class="col-6 col-lg-3"><x-stat label="Expenses to approve" :value="\App\Domain\Expenses\Models\Expense::where('status', 'submitted')->count()"
                    :href="route('expenses.index', ['filters' => ['status' => 'submitted']])" tone="warning" icon="receipt" /></div>
            @endcan
            @can('maintenance.view')
                @php
                    $serviceDue = \App\Domain\Maintenance\Maintenance::dueList($current->today())->filter(fn ($r) => in_array($r['status']['state'], ['overdue', 'due_soon'], true));
                @endphp
                <div class="col-6 col-lg-3"><x-stat label="Service due" :value="$serviceDue->count()" :href="route('maintenance.index')"
                    :tone="$serviceDue->contains(fn ($r) => $r['status']['state'] === 'overdue') ? 'danger' : 'warning'" icon="wrench" /></div>
            @endcan
            @can('drivers.view')
                <div class="col-6 col-lg-3"><x-stat label="Active drivers" :value="$counts['drivers_active']" :href="route('drivers.index', ['filters' => ['status' => 'active']])" icon="id-card" /></div>
            @endcan
            @can('bookings.review')
                <div class="col-6 col-lg-3"><x-stat label="Enquiries to review" :value="\App\Domain\Bookings\Models\Booking::where('status', 'pending')->count()"
                    :href="route('bookings.index', ['filters' => ['status' => 'pending']])" tone="warning" icon="hourglass" /></div>
            @endcan
            @can('bookings.manage')
                @php
                    // Due today or earlier, in the business's own day.
                    $followUps = \App\Domain\Bookings\Models\BookingFollowUp::with('booking.customer')->whereNull('done_at')
                        ->where('due_at', '<', $current->today()->addDay()->utc())->orderBy('due_at')->get();
                @endphp
                <div class="col-6 col-lg-3"><x-stat label="Follow-ups due" :value="$followUps->count()" href="#follow-ups"
                    :tone="$followUps->contains(fn ($f) => $f->due_at->isPast()) ? 'danger' : 'warning'" icon="phone-call" /></div>
            @endcan
        </div>

        @can('bookings.manage')
            @if ($followUps->isNotEmpty())
                <x-card title="Follow-ups due" flush class="mb-4" id="follow-ups">
                    <ul class="list-group list-group-flush">
                        @foreach ($followUps->take(10) as $followUp)
                            <li class="list-group-item">
                                <div class="d-flex flex-wrap justify-content-between gap-2">
                                    <span><a href="{{ route('bookings.show', $followUp->booking) }}">{{ $followUp->booking->number }}</a> · {{ $followUp->booking->customer->name }}</span>
                                    <span @class(['small', 'text-danger-emphasis fw-medium' => $followUp->due_at->isPast(), 'text-body-secondary' => ! $followUp->due_at->isPast()])>
                                        {{ $followUp->due_at->copy()->timezone($current->get()->timezone)->format('d M, H:i') }}
                                    </span>
                                </div>
                                <div class="small">{{ $followUp->note }}</div>
                            </li>
                        @endforeach
                    </ul>
                    @if ($followUps->count() > 10)<p class="small text-body-secondary p-3 mb-0">And {{ $followUps->count() - 10 }} more, on their bookings.</p>@endif
                </x-card>
            @endif
        @endcan

        @can('documents.view')
            <h2 class="h3 mb-3">Documents</h2>
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3"><x-stat label="Expired" :value="$counts['documents']['expired']" :href="$documentList('expired')" tone="danger" icon="circle-alert" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Expiring within 30 days" :value="$counts['documents']['expiring']" :href="$documentList('expiring')" tone="warning" icon="clock" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Missing" :value="$counts['documents']['missing']" :href="$documentList('missing')" tone="danger" icon="file-warning" /></div>
            </div>
        @endcan

        @can('money.view')
            @php
                $money = \App\Domain\Reports\Finance::position();
                $today = $current->today();
                $thisMonth = \App\Domain\Reports\Finance::summary($today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString());
                $lastMonth = \App\Domain\Reports\Finance::summary($today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString());
                $format = fn (int $minor) => \App\Support\Money::format($minor);
            @endphp
            <h2 class="h3 mb-3">Money</h2>
            <div class="row g-3 mb-4">
                <div class="col-6 col-lg-3"><x-stat label="In cash, bank and FASTag" :value="$money['money']" :display="$format($money['money'])" :href="route('money.accounts')" icon="wallet" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Customers owe" :value="$money['customers_owe']" :display="$format($money['customers_owe'])" :href="route('money.receivables')" tone="warning" icon="file-check" /></div>
                <div class="col-6 col-lg-3">
                    <x-stat :label="$money['drivers_hold'] > $money['drivers_owed'] ? 'Drivers hold' : 'Owed to drivers'" :value="max($money['drivers_hold'], $money['drivers_owed'])"
                        :display="$format(max($money['drivers_hold'], $money['drivers_owed']))" :href="route('money.drivers')" icon="hand-coins" />
                </div>
                <div class="col-6 col-lg-3">
                    <x-stat label="Profit this month" :value="$thisMonth['profit']" :display="$format($thisMonth['profit'])" :href="route('money.profit')"
                        :tone="$thisMonth['profit'] < 0 ? 'danger' : 'success'" icon="chart-column" />
                </div>
            </div>
            <p class="small text-body-secondary mt-n2 mb-4">
                This month: income {{ $format($thisMonth['income']) }}, costs {{ $format($thisMonth['costs']) }}. Last month's profit: {{ $format($lastMonth['profit']) }}.
                @if ($money['customer_advances'])Customers have paid {{ $format($money['customer_advances']) }} in advance.@endif
            </p>
        @endcan

        @can('gps.view')
            @php
                $week = \App\Domain\Telemetry\Insights::week();
                $insights = \App\Domain\Telemetry\Insights::all();
            @endphp
            <h2 class="h3 mb-3">GPS this week</h2>
            <div class="row g-3 mb-3">
                <div class="col-6 col-lg-3"><x-stat label="Km driven" :value="$week['km']" :display="number_format($week['km'], 1)" :href="route('gps.report')" icon="route" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Km with no duty" :value="$week['km_no_duty']" :display="number_format($week['km_no_duty'], 1)" :href="route('gps.analytics')" tone="warning" icon="circle-pause" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Engine on, standing" :value="$week['idle']" :display="\App\Domain\Telemetry\Track::duration($week['idle'])" :href="route('gps.analytics')" tone="warning" icon="timer" /></div>
                <div class="col-6 col-lg-3"><x-stat label="Over the speed limit" :value="$week['overspeeds']" :display="$week['overspeeds'].' '.Str::plural('time', $week['overspeeds'])" :href="route('gps.report')" tone="danger" icon="triangle-alert" /></div>
            </div>
            <x-card title="Insights" flush class="mb-4">
                <x-slot:actions><a href="{{ route('insights.index') }}" class="small">All insights</a></x-slot:actions>
                @if ($insights === [])
                    <p class="p-3 mb-0 text-body-secondary">Nothing needs attention from the last four weeks of GPS, fuel and duties.</p>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach (array_slice($insights, 0, 3) as $f)
                            @php [$label, $tone, $icon] = \App\Domain\Telemetry\Insights::SEVERITIES[$f['severity']]; @endphp
                            <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                                <span>@if ($f['link'])<a href="{{ $f['link'] }}" class="fw-medium">{{ $f['title'] }}</a>@else<span class="fw-medium">{{ $f['title'] }}</span>@endif
                                    <span class="small text-body-secondary">· {{ $f['vehicle'] }}</span></span>
                                <x-status :tone="$tone" :icon="$icon">{{ $label }}</x-status>
                            </li>
                        @endforeach
                        @if (count($insights) > 3)<li class="list-group-item small"><a href="{{ route('insights.index') }}">{{ count($insights) - 3 }} more</a></li>@endif
                    </ul>
                @endif
            </x-card>
        @endcan

        <div class="row g-4">
            @can('documents.view')
                <div class="col-lg-7">
                    <x-card title="Needs attention" flush>
                        <x-slot:actions><a href="{{ route('documents.index') }}" class="small">All documents</a></x-slot:actions>
                        @if ($attention->isEmpty())
                            <x-empty-state title="All documents are in order" icon="circle-check">Nothing is expired, expiring within 30 days or missing.</x-empty-state>
                        @else
                            <ul class="list-group list-group-flush">
                                @foreach ($attention as $document)
                                    @php $status = $document->status(); @endphp
                                    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <div>
                                            <a href="{{ route('documents.show', $document) }}" class="fw-medium">{{ $document->label() }}</a>
                                            <span class="text-body-secondary">· <a href="{{ DocumentController::ownerUrl($document->documentable) }}" class="text-reset">{{ $ownerName($document) }}</a></span>
                                            @if ($document->expires_on)<div class="small text-body-secondary">Valid until {{ $document->expires_on->format('d M Y') }}</div>@endif
                                        </div>
                                        <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-card>
                </div>
            @endcan

            @can('activity.view')
                <div class="col-lg-5">
                    <x-card title="Recent activity">
                        <x-slot:actions><a href="{{ route('activity.index') }}" class="small">All activity</a></x-slot:actions>
                        <x-audit-trail :entries="\App\Domain\Audit\AuditLog::with(['user', 'subject'])->latest('id')->limit(8)->get()" show-subject compact />
                    </x-card>
                </div>
            @endcan
        </div>
    @endif
</x-layouts::app>
