@php
    use App\Support\Money;
    $query = fn (array $extra) => route('money.profit', array_merge(request()->only(['period', 'from', 'to', 'view']), $extra));
    $profitClass = fn (int $p) => $p < 0 ? 'text-danger-emphasis' : '';
    $periods = ['month' => 'This month', 'last_month' => 'Last month', 'fy' => 'This financial year', 'custom' => 'Dates…'];
@endphp

<x-layouts::app title="Profit">
    <x-report-header :title="'Profit by '.($view === 'duty' ? 'duty' : 'vehicle')"
        :period="\Illuminate\Support\Carbon::parse($from)->format('d M Y').' to '.\Illuminate\Support\Carbon::parse($to)->format('d M Y')">
        @can('data.export')
            <x-slot:actions><x-button variant="secondary" icon="download" :href="$query(['format' => 'csv'])">Export CSV</x-button></x-slot:actions>
        @endcan
    </x-report-header>

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <input type="hidden" name="view" value="{{ $view }}">
        <div>
            <x-input name="period" label="Period" type="select">
                @foreach ($periods as $value => $label)<option value="{{ $value }}" @selected($period === $value)>{{ $label }}</option>@endforeach
            </x-input>
        </div>
        <div><x-input name="from" label="From" type="date" :value="$from" /></div>
        <div><x-input name="to" label="To" type="date" :value="$to" /></div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>
    <p class="small text-body-secondary mt-n2 no-print">Pick "Dates…" to use the From and To dates. Figures come from the books: approved expenses, issued invoices and trip pay.</p>

    <div class="row g-3 mb-4">
        <div class="col-sm-4"><x-stat label="Income" :value="$summary['income']" :display="Money::format($summary['income'])" icon="trending-up" /></div>
        <div class="col-sm-4"><x-stat label="Costs" :value="$summary['costs']" :display="Money::format($summary['costs'])" icon="receipt" /></div>
        <div class="col-sm-4"><x-stat label="Profit" :value="$summary['profit']" :display="Money::format($summary['profit'])" :tone="$summary['profit'] < 0 ? 'danger' : 'success'" icon="chart-column" /></div>
    </div>

    <ul class="nav nav-tabs mb-0">
        <li class="nav-item"><a @class(['nav-link', 'active' => $view === 'vehicle']) @if ($view === 'vehicle') aria-current="page" @endif href="{{ $query(['view' => 'vehicle']) }}">By vehicle</a></li>
        <li class="nav-item"><a @class(['nav-link', 'active' => $view === 'duty']) @if ($view === 'duty') aria-current="page" @endif href="{{ $query(['view' => 'duty']) }}">By duty</a></li>
    </ul>

    <x-card flush class="border-top-0 rounded-top-0">
        @if ($rows->isEmpty())
            <x-empty-state title="Nothing in this period" icon="chart-column">Income appears when invoices are issued; costs when expenses are approved and duties with trip pay are completed.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    @if ($view === 'vehicle')
                        <thead><tr><th scope="col">Vehicle</th><th scope="col" class="text-end">Km driven</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Costs</th><th scope="col" class="text-end">Profit</th><th scope="col" class="text-end">Profit per km</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                <tr>
                                    <td>@if ($row['vehicle'])<a href="{{ route('vehicles.show', $row['vehicle']) }}" class="fw-medium">{{ $row['vehicle']->displayRegistration() }}</a>@else<span class="text-body-secondary">Not linked to a vehicle</span>@endif</td>
                                    <td class="text-end num">{{ $row['km'] ? number_format($row['km']) : '—' }}</td>
                                    <td class="text-end num">{{ Money::format($row['income']) }}</td>
                                    <td class="text-end num">{{ Money::format($row['costs']) }}</td>
                                    <td class="text-end num fw-semibold {{ $profitClass($row['profit']) }}">{{ Money::format($row['profit']) }}</td>
                                    <td class="text-end num">{{ $row['per_km'] !== null ? Money::format($row['per_km']) : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    @else
                        <thead><tr><th scope="col">Duty</th><th scope="col">Customer</th><th scope="col">Vehicle</th><th scope="col" class="text-end">Km</th><th scope="col" class="text-end">Income</th><th scope="col" class="text-end">Costs</th><th scope="col" class="text-end">Profit</th></tr></thead>
                        <tbody>
                            @foreach ($rows as $row)
                                @php $duty = $row['duty']; @endphp
                                <tr>
                                    <td>
                                        @if ($duty)<a href="{{ route('duties.show', $duty) }}" class="fw-medium text-nowrap">{{ $duty->number }}</a><div class="small text-body-secondary">{{ $duty->planned_start_at->format('d M Y') }}</div>
                                        @else<span class="text-body-secondary">Not linked to a duty</span>@endif
                                    </td>
                                    <td>{{ $duty?->booking?->customer?->name ?? '—' }}</td>
                                    <td>{{ $duty?->vehicle?->displayRegistration() ?? '—' }}</td>
                                    <td class="text-end num">{{ $row['km'] !== null ? number_format($row['km']) : '—' }}</td>
                                    <td class="text-end num">{{ Money::format($row['income']) }}</td>
                                    <td class="text-end num">{{ Money::format($row['costs']) }}</td>
                                    <td class="text-end num fw-semibold {{ $profitClass($row['profit']) }}">{{ Money::format($row['profit']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endif
                </table>
            </div>
        @endif
    </x-card>
    <p class="small text-body-secondary mt-2">Toll, parking and permits passed on to customers count as income and as cost, so they do not change profit. A cancelled invoice reduces income in the month it was cancelled.</p>
</x-layouts::app>
