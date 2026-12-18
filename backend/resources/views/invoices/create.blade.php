@php
    use App\Support\Money;
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    // Draft lines, then two blank rows for anything extra (e.g. waiting charges, or a discount as -500).
    $rows = old('lines', [
        ...array_map(fn ($l) => ['label' => $l['label'], 'detail' => $l['detail'],
            'amount' => ($l['amount_minor'] < 0 ? '-' : '').Money::toInput(abs($l['amount_minor']))], $draft['trip']),
        ['label' => '', 'detail' => '', 'amount' => ''], ['label' => '', 'detail' => '', 'amount' => ''],
    ]);
    $checkedCharges = old('expenses', $draft['charges']->pluck('id')->map(fn ($id) => (string) $id)->all());
@endphp

<x-layouts::app :title="'Invoice for '.$booking->number">
    <x-page-header :title="'Invoice for '.$booking->number" />
    <p class="text-body-secondary mt-n2 mb-4">{{ $booking->customer->name }} · {{ $booking->route() }}</p>
    <x-error-summary class="mb-4" />
    @if ($errors->has('booking'))<div class="alert alert-danger" role="alert">{{ $errors->first('booking') }}</div>@endif

    <form method="POST" action="{{ route('invoices.store', $booking) }}" novalidate style="max-width: 960px">
        @csrf
        <x-card title="Trip" class="mb-4">
            @if ($draft['actual_km'] !== null)
                <p class="small text-body-secondary">Priced on the agreed tariff with the <strong>{{ number_format($draft['actual_km']) }} km</strong> driven (odometer), instead of the {{ number_format($draft['quoted_km']) }} km quoted. Change anything before issuing.</p>
            @elseif ($booking->acceptedQuotation)
                <p class="small text-body-secondary">No completed duty with odometer readings yet, so this uses the quoted {{ number_format($draft['quoted_km']) }} km.</p>
            @else
                <p class="small text-body-secondary">This booking has no accepted quote: enter the lines yourself.</p>
            @endif
            @error('lines')<div class="alert alert-danger py-2" role="alert">{{ $message }}</div>@enderror
            <div class="table-responsive">
                <table class="table align-top mb-0">
                    <thead><tr><th scope="col">Description</th><th scope="col">Detail</th><th scope="col" class="text-end" style="width: 11rem">Amount (₹)</th></tr></thead>
                    <tbody>
                        @foreach ($rows as $i => $row)
                            <tr>
                                <td><input type="text" name="lines[{{ $i }}][label]" value="{{ $row['label'] }}" class="form-control" aria-label="Line {{ $i + 1 }} description"></td>
                                <td><input type="text" name="lines[{{ $i }}][detail]" value="{{ $row['detail'] }}" class="form-control" aria-label="Line {{ $i + 1 }} detail"></td>
                                <td>
                                    <input type="text" name="lines[{{ $i }}][amount]" value="{{ $row['amount'] }}" inputmode="decimal"
                                        @class(['form-control text-end num', 'is-invalid' => $errors->has("lines.{$i}.amount")]) aria-label="Line {{ $i + 1 }} amount"
                                        @error("lines.{$i}.amount") aria-describedby="line-{{ $i }}-error" @enderror>
                                    @error("lines.{$i}.amount")<div id="line-{{ $i }}-error" class="invalid-feedback">{{ $message }}</div>@enderror
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small text-body-secondary mb-0 mt-2">Leave a row empty to skip it. A discount is a negative amount, e.g. -500.</p>
        </x-card>

        <x-card title="Toll, parking and permits at actuals" class="mb-4">
            @error('expenses')<div class="alert alert-danger py-2" role="alert">{{ $message }}</div>@enderror
            @forelse ($draft['charges'] as $expense)
                <div class="form-check d-flex justify-content-between gap-3 py-1">
                    <span>
                        <input class="form-check-input" type="checkbox" name="expenses[]" value="{{ $expense->id }}" id="expense-{{ $expense->id }}" @checked(in_array((string) $expense->id, $checkedCharges, true))>
                        <label class="form-check-label" for="expense-{{ $expense->id }}">{{ $expense->category->label() }} · {{ $expense->spent_on->format('d M') }}@if ($expense->description) · {{ $expense->description }}@endif</label>
                    </span>
                    <span class="num">{{ Money::format($expense->amount_minor) }}</span>
                </div>
            @empty
                <p class="text-body-secondary mb-0">No approved charges to pass on. Charges appear here once their expenses are approved and marked "charge the customer".</p>
            @endforelse
        </x-card>

        <x-card class="mb-4">
            <div class="row">
                <div class="col-sm-4"><x-input name="invoice_date" label="Invoice date" type="date" :value="$today" required /></div>
                <div class="col-sm-4"><x-input name="due_date" label="Due by" type="date" help="Optional." /></div>
            </div>
            <x-input name="notes" label="Notes on the invoice" type="textarea" help="e.g. bank details or UPI ID for payment." />
        </x-card>

        <div class="d-flex gap-2">
            <x-button type="submit" icon="file-check">Issue invoice</x-button>
            <x-button variant="secondary" :href="route('bookings.show', $booking)">Cancel</x-button>
        </div>
        <p class="small text-body-secondary mt-2">Once issued, an invoice is not edited: cancel it and issue a new one if something is wrong.</p>
    </form>
</x-layouts::app>
