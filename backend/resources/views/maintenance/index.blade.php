@php use App\Support\Money; $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString(); @endphp

<x-layouts::app title="Maintenance">
    <x-report-header title="Maintenance" :period="'Service status as of '.\Illuminate\Support\Carbon::parse($today)->format('d M Y')" />
    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    @if ($open->isNotEmpty())
        <x-card title="In the garage now" class="mb-4" flush>
            <ul class="list-group list-group-flush">
                @foreach ($open as $job)
                    <li class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span>
                            <a href="{{ route('vehicles.show', $job->vehicle) }}" class="fw-medium">{{ $job->vehicle->displayRegistration() }}</a>
                            <span class="small text-body-secondary">· since {{ $job->started_on->format('d M Y') }}@if ($job->garage) · {{ $job->garage }}@endif</span>
                        </span>
                        @can('maintenance.manage')
                            <form method="POST" action="{{ route('maintenance.finish', $job) }}" class="d-flex align-items-center gap-2 no-print">
                                @csrf
                                <label for="finished-{{ $job->id }}" class="visually-hidden">Back on the road on</label>
                                <input type="date" name="finished_on" id="finished-{{ $job->id }}" value="{{ $today }}" class="form-control form-control-sm" style="width: auto">
                                <x-button type="submit" size="sm" icon="circle-check">Back on the road</x-button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <x-card title="Service schedule" class="mb-4" flush>
        @if ($due->isEmpty())
            <x-empty-state title="No service schedules yet" icon="wrench">Set up the schedule on each vehicle's page: service, tyres, battery and AC are added in one click.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th scope="col">Vehicle</th><th scope="col">Item</th><th scope="col">Last done</th><th scope="col">Next</th><th scope="col">Status</th></tr></thead>
                    <tbody>
                        @foreach ($due as $row)
                            @php $s = $row['schedule']; @endphp
                            <tr>
                                <td><a href="{{ route('vehicles.show', $s->vehicle) }}" class="fw-medium text-nowrap">{{ $s->vehicle->displayRegistration() }}</a></td>
                                <td>{{ $s->label }}<div class="small text-body-secondary">{{ $s->interval() }}</div></td>
                                <td class="small">{{ $s->last_done_on?->format('d M Y') ?? '—' }}@if ($s->last_done_km !== null)<div class="num">{{ number_format($s->last_done_km) }} km</div>@endif</td>
                                <td class="small">{{ $row['status']['text'] }}</td>
                                <td>@include('maintenance._status', ['state' => $row['status']['state']])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
    @if ($vehiclesWithout->isNotEmpty())
        <p class="small text-body-secondary">No schedule yet for: @foreach ($vehiclesWithout as $v)<a href="{{ route('vehicles.show', $v) }}">{{ $v->displayRegistration() }}</a>@if (! $loop->last), @endif @endforeach.</p>
    @endif

    <x-card title="Recent garage visits" flush>
        @if ($recent->isEmpty())
            <p class="text-body-secondary px-3 py-3 mb-0">Nothing recorded yet.</p>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th scope="col">Date</th><th scope="col">Vehicle</th><th scope="col">Work</th><th scope="col" class="text-end">Odometer</th><th scope="col" class="text-end">Bill</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $job)
                            <tr>
                                <td class="text-nowrap">{{ $job->started_on->format('d M Y') }}</td>
                                <td><a href="{{ route('vehicles.show', $job->vehicle) }}">{{ $job->vehicle->displayRegistration() }}</a></td>
                                <td>{{ collect($job->done_items)->implode(', ') ?: '—' }}@if ($job->garage)<div class="small text-body-secondary">{{ $job->garage }}</div>@endif @if ($job->description)<div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($job->description, 120) }}</div>@endif</td>
                                <td class="text-end num">{{ $job->odometer_km !== null ? number_format($job->odometer_km).' km' : '—' }}</td>
                                <td class="text-end num">{{ $job->expense ? Money::format($job->expense->amount_minor) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-layouts::app>
