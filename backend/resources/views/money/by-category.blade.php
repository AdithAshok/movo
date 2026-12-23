@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;
    $max = max([1, ...array_column($report['income'], 'amount'), ...array_column($report['expense'], 'amount')]);   // the longest bar
@endphp

<x-layouts::app title="By category">
    <x-report-header :title="'Income and expenses by category'.($vehicle ? ' · '.$vehicle->displayRegistration() : '').($driver ? ' · '.$driver->name : '')"
        :period="Carbon::parse($from)->format('d M Y').' to '.Carbon::parse($to)->format('d M Y')" />

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="from" label="From" type="date" :value="$from" /></div>
        <div><x-input name="to" label="To" type="date" :value="$to" /></div>
        <div>
            <x-input name="vehicle" label="Vehicle" type="select">
                <option value="">All vehicles</option>
                @foreach ($vehicles as $option)<option value="{{ $option->id }}" @selected($vehicle?->id === $option->id)>{{ $option->displayRegistration() }}</option>@endforeach
            </x-input>
        </div>
        <div>
            <x-input name="driver" label="Driver" type="select">
                <option value="">All drivers</option>
                @foreach ($drivers as $option)<option value="{{ $option->id }}" @selected($driver?->id === $option->id)>{{ $option->name }}</option>@endforeach
            </x-input>
        </div>
        <div class="mb-3 d-flex gap-2">
            <x-button type="submit" variant="secondary">Show</x-button>
            @can('data.export')<x-button variant="ghost" icon="download" :href="request()->fullUrlWithQuery(['format' => 'csv'])">CSV</x-button>@endcan
            <x-button variant="ghost" icon="tags" :href="route('money.categories')">Categories</x-button>
        </div>
    </form>

    @foreach (['income' => 'Income', 'expense' => 'Expenses'] as $type => $heading)
        <x-card :title="$heading" class="mb-3">
            @forelse ($report[$type] as $row)
                <div class="mb-2">
                    <div class="d-flex justify-content-between gap-2"><span>{{ $row['label'] }}</span><span class="num fw-medium">{{ Money::format($row['amount']) }}</span></div>
                    @if ($row['amount'] > 0)
                        <div class="progress" style="height: 6px" role="presentation"><div @class(['progress-bar', 'bg-success' => $type === 'income', 'bg-warning' => $type === 'expense']) style="width: {{ round($row['amount'] / $max * 100, 1) }}%"></div></div>
                    @endif
                </div>
            @empty
                <p class="text-body-secondary mb-0">None in this period.</p>
            @endforelse
            <div class="d-flex justify-content-between fw-semibold border-top pt-2 mt-2"><span>Total {{ strtolower($heading) }}</span><span class="num">{{ Money::format($report[$type.'_total']) }}</span></div>
        </x-card>
    @endforeach
    <div class="d-flex justify-content-between fw-bold fs-5 px-1">
        <span>{{ $report['profit'] < 0 ? 'Loss' : 'Profit' }}</span>
        <span @class(['num', 'text-danger-emphasis' => $report['profit'] < 0])>{{ Money::format(abs($report['profit'])) }}</span>
    </div>
    <p class="small text-body-secondary mt-2">
        From the books, so the totals equal profit and loss. Approved bills and recorded income count under their category; invoices, driver pay and
        other entries under the category or account they post to.{{ $vehicle || $driver ? ' Only entries linked to this vehicle or driver are counted.' : '' }}
    </p>
</x-layouts::app>
