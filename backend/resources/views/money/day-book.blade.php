@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;
@endphp

<x-layouts::app title="Day book">
    <x-report-header title="Day book" :period="Carbon::parse($from)->format('d M Y').' to '.Carbon::parse($to)->format('d M Y')">
        @can('data.export')
            <x-slot:actions><x-button variant="secondary" icon="download" :href="route('money.day-book', ['from' => $from, 'to' => $to, 'format' => 'csv'])">Export CSV</x-button></x-slot:actions>
        @endcan
    </x-report-header>

    <form method="GET" class="d-flex flex-wrap align-items-end gap-2 mb-3 no-print">
        <div><x-input name="from" label="From" type="date" :value="$from" /></div>
        <div><x-input name="to" label="To" type="date" :value="$to" /></div>
        <div class="mb-3"><x-button type="submit" variant="secondary">Show</x-button></div>
    </form>

    <x-card flush>
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead><tr><th scope="col">Date</th><th scope="col">Entry</th><th scope="col">Account</th><th scope="col">For</th><th scope="col" class="text-end">Debit</th><th scope="col" class="text-end">Credit</th></tr></thead>
                @forelse ($entries as $entry)
                    <tbody>
                        <tr class="table-light">
                            <td class="text-nowrap">{{ $entry->entry_date->format('d M Y') }}</td>
                            <td class="num"><a href="{{ route('money.entries.show', $entry) }}">{{ $entry->number }}</a></td>
                            <td colspan="4">{{ $entry->narration }}</td>
                        </tr>
                        @foreach ($entry->lines as $line)
                            <tr>
                                <td colspan="2"></td>
                                <td class="ps-4">{{ $line->account->name }}@if ($line->memo)<div class="small text-body-secondary">{{ $line->memo }}</div>@endif</td>
                                <td class="small">{{ collect([$line->vehicle?->displayRegistration(), $line->party?->name, $line->driver?->name])->filter()->implode(' · ') }}</td>
                                <td class="text-end num">{{ $line->debit_minor ? Money::format($line->debit_minor) : '' }}</td>
                                <td class="text-end num">{{ $line->credit_minor ? Money::format($line->credit_minor) : '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @empty
                    <tbody><tr><td colspan="6" class="text-body-secondary">No entries in this period.</td></tr></tbody>
                @endforelse
            </table>
        </div>
    </x-card>
    <div class="mt-3 no-print">{{ $entries->links() }}</div>
</x-layouts::app>
