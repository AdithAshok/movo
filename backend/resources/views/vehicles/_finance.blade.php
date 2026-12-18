{{-- Vehicle page: cost, loan, EMIs and depreciation from the books. Needs $vehicle; shown with money.view. --}}
@php
    use App\Domain\Ledger\Ledger;
    use App\Domain\Ledger\Models\Account;
    use App\Domain\Ledger\VehicleFinance;
    use App\Support\Money;
    $canManage = auth()->user()->can('money.manage');
    $booksStart = Ledger::booksStart();
    $inBooks = VehicleFinance::inBooks($vehicle);
    $moneyAccounts = $canManage ? Account::money()->get() : collect();
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    if ($inBooks) {
        $bookValue = VehicleFinance::bookValue($vehicle);
        $owed = VehicleFinance::loanOwed($vehicle);
        $fy = VehicleFinance::lastEndedYear();
        $dep = $fy ? VehicleFinance::depreciation($vehicle, $fy) : null;
    }
@endphp
<x-card title="Cost and loan" class="mt-4">
    @if ($inBooks)
        <dl class="row mb-0">
            <dt class="col-6 fw-medium text-body-secondary">Book value</dt><dd class="col-6 text-end num">{{ Money::format($bookValue) }}</dd>
            <dt class="col-6 fw-medium text-body-secondary">Loan still owed</dt><dd class="col-6 text-end num">{{ Money::format($owed) }}</dd>
            @if ($vehicle->loan_lender || $vehicle->loan_emi_minor)
                <dt class="col-6 fw-medium text-body-secondary">Loan</dt>
                <dd class="col-6 text-end">{{ collect([$vehicle->loan_lender, $vehicle->loan_rate !== null ? (float) $vehicle->loan_rate.'%' : null, $vehicle->loan_emi_minor ? 'EMI '.Money::format($vehicle->loan_emi_minor) : null])->filter()->implode(' · ') }}</dd>
            @endif
            <dt class="col-6 fw-medium text-body-secondary">Depreciation</dt><dd class="col-6 text-end mb-0">{{ (float) $vehicle->depreciation_rate }}% a year, written-down value</dd>
        </dl>
        @if ($canManage)
            <div class="d-flex flex-wrap gap-2 mt-3">
                @if ($owed > 0 && $moneyAccounts->isNotEmpty())
                    <x-button size="sm" variant="secondary" icon="banknote" data-bs-toggle="modal" data-bs-target="#pay-emi">Pay EMI</x-button>
                @endif
                @if ($dep && ! $dep['posted'] && $dep['amount'] > 0)
                    <form method="POST" action="{{ route('money.vehicles.depreciation', $vehicle) }}">
                        @csrf
                        <x-button type="submit" size="sm" variant="secondary" icon="trending-down">Post depreciation to {{ \Illuminate\Support\Carbon::parse($dep['to'])->format('d M Y') }}: {{ Money::format($dep['amount']) }}</x-button>
                    </form>
                @endif
            </div>
            @if ($dep && $dep['posted'])<p class="small text-body-secondary mt-2 mb-0">Depreciation to {{ \Illuminate\Support\Carbon::parse($dep['to'])->format('d M Y') }} is posted.</p>@endif
            @if (! $dep)<p class="small text-body-secondary mt-2 mb-0">Depreciation can be posted once a financial year has ended.</p>@endif
        @endif
    @elseif (! $canManage)
        <p class="text-body-secondary mb-0">Not in the books yet.</p>
    @elseif (! $booksStart)
        <p class="text-body-secondary mb-0">Set when your books start on <a href="{{ route('money.accounts') }}">Money accounts</a>, then record this vehicle's cost and loan here.</p>
    @else
        <p class="text-body-secondary">Record what the vehicle is worth and its loan, so the balance sheet shows them and EMIs split into interest and repayment.</p>
        <form method="POST" action="{{ route('money.vehicles.books', $vehicle) }}" novalidate>
            @csrf
            <x-input name="bought_on" label="Bought on" type="date" :value="$vehicle->purchase_date?->toDateString()" required
                :help="'Bought before '.\Illuminate\Support\Carbon::parse($booksStart)->format('d M Y').' (the books start)? Then enter its value and loan on that day: they become opening balances.'" />
            <x-input name="value" label="Price, or value when the books start" prefix="₹" inputmode="decimal" class="num" :value="$vehicle->purchase_price_minor ? Money::toInput($vehicle->purchase_price_minor) : ''" required />
            <x-input name="loan" label="Loan, or still owed when the books start" prefix="₹" inputmode="decimal" class="num" />
            @if ($moneyAccounts->isNotEmpty())
                <x-input name="paid_from" label="Down payment paid from" type="select" help="Only for a vehicle bought after the books start: price less loan.">
                    <option value="">—</option>
                    @foreach ($moneyAccounts as $account)<option value="{{ $account->id }}" @selected((string) old('paid_from') === (string) $account->id)>{{ $account->name }}</option>@endforeach
                </x-input>
            @endif
            <div class="row g-2">
                <div class="col-sm-6"><x-input name="loan_lender" label="Lender" /></div>
                <div class="col-sm-3"><x-input name="loan_rate" label="Interest % a year" inputmode="decimal" class="num" /></div>
                <div class="col-sm-3"><x-input name="loan_emi" label="EMI" prefix="₹" inputmode="decimal" class="num" /></div>
            </div>
            <x-input name="depreciation_rate" label="Depreciation % a year" inputmode="decimal" class="num" :value="(float) $vehicle->depreciation_rate" required
                help="Written-down value. 30% is the Income Tax rate for vehicles run on hire; ask your accountant." />
            <x-button type="submit" size="sm">Put in the books</x-button>
        </form>
    @endif
</x-card>

@if ($inBooks && $canManage && $owed > 0 && $moneyAccounts->isNotEmpty())
    <x-modal id="pay-emi" title="Pay EMI">
        <form method="POST" action="{{ route('money.vehicles.emi', $vehicle) }}" id="emi-form" novalidate>
            @csrf
            <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
            <x-input name="paid_on" label="Paid on" type="date" :value="$today" required />
            <x-input name="amount" label="Amount paid" prefix="₹" inputmode="decimal" class="num" :value="$vehicle->loan_emi_minor ? Money::toInput($vehicle->loan_emi_minor) : ''" required />
            <x-input name="interest" label="Of which interest" prefix="₹" inputmode="decimal" class="num" :value="Money::toInput(VehicleFinance::suggestedInterest($vehicle))" required
                help="Worked out from what is owed and the rate. Use the figure on the bank's loan statement if it differs." />
            <x-input name="paid_from" label="Paid from" type="select" required>
                @foreach ($moneyAccounts as $account)<option value="{{ $account->id }}" @selected($account->money_kind === 'bank')>{{ $account->name }}</option>@endforeach
            </x-input>
        </form>
        <x-slot:footer>
            <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
            <x-button type="submit" form="emi-form">Record EMI</x-button>
        </x-slot:footer>
    </x-modal>
@endif
