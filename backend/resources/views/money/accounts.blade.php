@php
    use App\Domain\Ledger\Models\Account;
    use App\Support\Money;
    $canManage = auth()->user()->can('money.manage');
@endphp

<x-layouts::app title="Money accounts">
    <x-page-header title="Money accounts">
        @if ($canManage && $booksStart)
            <x-slot:actions>
                @if ($accounts->count() >= 2)
                    <x-button variant="secondary" icon="arrow-left-right" data-bs-toggle="modal" data-bs-target="#transfer">Transfer</x-button>
                @endif
                @if ($accounts->isNotEmpty())
                    <x-button variant="secondary" icon="user-round" data-bs-toggle="modal" data-bs-target="#owner-money">Owner's money</x-button>
                @endif
                <x-button variant="secondary" icon="book-open" :href="route('money.journal.create')">Journal entry</x-button>
                <x-button icon="plus" data-bs-toggle="modal" data-bs-target="#add-account">Add account</x-button>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    @if (! $booksStart)
        <x-card title="When do your books start?" class="mb-4" style="max-width: 720px">
            <p class="text-body-secondary">Opening balances are dated on this day, and nothing can be recorded before it. Usually the start of the financial year.</p>
            @if ($canManage)
                <form method="POST" action="{{ route('money.books-start') }}" class="d-flex flex-wrap align-items-end gap-2" novalidate>
                    @csrf @method('PUT')
                    <div><x-input name="books_start_on" label="Books start on" type="date" :value="$suggestedStart" required /></div>
                    <div class="mb-3"><x-button type="submit">Save</x-button></div>
                </form>
            @else
                <p class="mb-0">Ask someone who manages money to set it.</p>
            @endif
        </x-card>
    @else
        <p class="text-body-secondary">Books start on {{ \Illuminate\Support\Carbon::parse($booksStart)->format('d M Y') }}.@unless ($booksStartLocked) You can still change this until the first opening balance is entered.@endunless
            @if ($closedUntil = \App\Domain\Ledger\Ledger::closedUntil()) Closed up to {{ \Illuminate\Support\Carbon::parse($closedUntil)->format('d M Y') }}: nothing can be recorded on or before that day.@endif</p>
        @if ($canManage)
            <details class="mb-4">
                <summary class="small">Close a finished period</summary>
                <form method="POST" action="{{ route('money.books-closed') }}" class="d-flex flex-wrap align-items-end gap-2 mt-2" novalidate>
                    @csrf @method('PUT')
                    <div><x-input name="books_closed_until" label="Closed up to" type="date" :value="\App\Domain\Ledger\Ledger::closedUntil()"
                        help="After your accountant has checked a month or year. Leave empty to reopen." /></div>
                    <div class="mb-3"><x-button type="submit" variant="secondary">Save</x-button></div>
                </form>
            </details>
        @endif
    @endif

    <x-card flush>
        @if ($accounts->isEmpty())
            <x-empty-state title="No money accounts yet" icon="wallet">Add your cash, each bank account and the FASTag wallet, with what each held on the day the books start.</x-empty-state>
        @else
            <div class="table-responsive">
                <table class="table mb-0 align-middle">
                    <thead><tr><th scope="col">Account</th><th scope="col">Kind</th><th scope="col" class="text-end">Balance</th></tr></thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td><a href="{{ route('money.accounts.show', $account) }}" class="fw-medium">{{ $account->name }}</a></td>
                                <td>{{ Account::MONEY_KINDS[$account->money_kind] ?? $account->money_kind }}</td>
                                <td @class(['text-end num', 'text-danger-emphasis' => $balances[$account->id] < 0])>{{ Money::format($balances[$account->id]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr class="fw-semibold"><td colspan="2">Total</td><td class="text-end num">{{ Money::format($balances->sum()) }}</td></tr></tfoot>
                </table>
            </div>
        @endif
    </x-card>

    @if ($canManage && $booksStart)
        <x-modal id="add-account" title="Add money account">
            <form method="POST" action="{{ route('money.accounts.store') }}" id="add-account-form" novalidate>
                @csrf
                <x-input name="name" label="Name" required help="e.g. Cash in hand, SBI current account, FASTag." />
                <x-input name="money_kind" label="Kind" type="select" required>
                    @foreach (Account::MONEY_KINDS as $value => $label)
                        <option value="{{ $value }}" @selected(old('money_kind') === $value)>{{ $label }}</option>
                    @endforeach
                </x-input>
                <x-input name="opening_balance" label="Balance on {{ \Illuminate\Support\Carbon::parse($booksStart)->format('d M Y') }}" prefix="₹" inputmode="decimal" class="num"
                    help="What the account held when the books start. Leave empty for zero." />
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
                <x-button type="submit" form="add-account-form">Add account</x-button>
            </x-slot:footer>
        </x-modal>

        @if ($accounts->isNotEmpty())
            <x-modal id="owner-money" title="Owner's money">
                <form method="POST" action="{{ route('money.owner.store') }}" id="owner-form" novalidate>
                    @csrf
                    <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <fieldset class="mb-3">
                        <legend class="form-label fs-6">The owner</legend>
                        <div class="form-check"><input class="form-check-input" type="radio" name="direction" id="owner-in" value="in" @checked(old('direction', 'in') === 'in')><label class="form-check-label" for="owner-in">Put money into the business</label></div>
                        <div class="form-check"><input class="form-check-input" type="radio" name="direction" id="owner-out" value="out" @checked(old('direction') === 'out')><label class="form-check-label" for="owner-out">Took money out for personal use</label></div>
                    </fieldset>
                    <x-input name="account_id" label="Account" type="select" required>
                        @foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) old('account_id') === (string) $account->id)>{{ $account->name }}</option>@endforeach
                    </x-input>
                    <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required />
                    <x-input name="entry_on" label="Date" type="date" :value="app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString()" required />
                    <x-input name="note" label="Note" />
                </form>
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
                    <x-button type="submit" form="owner-form">Save</x-button>
                </x-slot:footer>
            </x-modal>
        @endif

        @if ($accounts->count() >= 2)
            <x-modal id="transfer" title="Move money between accounts">
                <form method="POST" action="{{ route('money.transfers.store') }}" id="transfer-form" novalidate>
                    @csrf
                    <input type="hidden" name="token" value="{{ \Illuminate\Support\Str::uuid() }}">
                    <x-input name="from_account_id" label="From" type="select" required>
                        @foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) old('from_account_id') === (string) $account->id)>{{ $account->name }}</option>@endforeach
                    </x-input>
                    <x-input name="to_account_id" label="To" type="select" required>
                        @foreach ($accounts as $account)<option value="{{ $account->id }}" @selected((string) old('to_account_id', $accounts->firstWhere('money_kind', 'wallet')?->id) === (string) $account->id)>{{ $account->name }}</option>@endforeach
                    </x-input>
                    <x-input name="amount" label="Amount" prefix="₹" inputmode="decimal" class="num" required />
                    <x-input name="transfer_on" label="Date" type="date" :value="app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString()" required />
                    <x-input name="note" label="Note" help="e.g. FASTag recharge, cash deposited." />
                </form>
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
                    <x-button type="submit" form="transfer-form">Move money</x-button>
                </x-slot:footer>
            </x-modal>
        @endif
    @endif
</x-layouts::app>
