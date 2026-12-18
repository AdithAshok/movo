@php
    use App\Domain\Ledger\Models\Account;
    $today = app(\App\Domain\Tenancy\CurrentOrganization::class)->today()->toDateString();
    $grouped = $accounts->groupBy('type');
@endphp

<x-layouts::app title="Journal entry">
    <x-page-header title="Journal entry">
        <x-slot:description>For entries no other page makes: a loan from a friend, rent, a correction. Debits must equal credits. Customer and driver balances change only from their own pages.</x-slot:description>
    </x-page-header>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />

    <form method="POST" action="{{ route('money.journal.store') }}" class="card mb-4" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ old('token', \Illuminate\Support\Str::uuid()) }}">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3"><x-input name="entry_on" label="Date" type="date" :value="$today" required /></div>
                <div class="col-md-9"><x-input name="narration" label="What is it for" required help="Shown on every account this entry touches." /></div>
            </div>
            @error('lines')<div class="alert alert-danger py-2" role="alert">{{ $message }}</div>@enderror
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th scope="col">Account</th><th scope="col" style="width: 9rem">Debit (₹)</th><th scope="col" style="width: 9rem">Credit (₹)</th><th scope="col">Vehicle</th><th scope="col">Note</th></tr></thead>
                    <tbody>
                        @for ($i = 0; $i < $rows; $i++)
                            @php
                                $err = fn (string $f) => $errors->first("lines.{$i}.{$f}");
                            @endphp
                            <tr>
                                <td>
                                    <label for="line-{{ $i }}-account" class="visually-hidden">Line {{ $i + 1 }} account</label>
                                    <select id="line-{{ $i }}-account" name="lines[{{ $i }}][account_id]" @class(['form-select', 'is-invalid' => $err('account_id')])>
                                        <option value="">—</option>
                                        @foreach ($grouped as $type => $list)
                                            <optgroup label="{{ Account::TYPES[$type] }}">
                                                @foreach ($list as $account)<option value="{{ $account->id }}" @selected((string) old("lines.{$i}.account_id") === (string) $account->id)>{{ $account->code }} · {{ $account->name }}</option>@endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                    @if ($err('account_id'))<div class="invalid-feedback">{{ $err('account_id') }}</div>@endif
                                </td>
                                @foreach (['debit' => 'Debit', 'credit' => 'Credit'] as $side => $sideLabel)
                                    <td>
                                        <label for="line-{{ $i }}-{{ $side }}" class="visually-hidden">Line {{ $i + 1 }} {{ strtolower($sideLabel) }}</label>
                                        <input id="line-{{ $i }}-{{ $side }}" name="lines[{{ $i }}][{{ $side }}]" value="{{ old("lines.{$i}.{$side}") }}" inputmode="decimal" @class(['form-control num', 'is-invalid' => $err($side)])>
                                        @if ($err($side))<div class="invalid-feedback">{{ $err($side) }}</div>@endif
                                    </td>
                                @endforeach
                                <td>
                                    <label for="line-{{ $i }}-vehicle" class="visually-hidden">Line {{ $i + 1 }} vehicle</label>
                                    <select id="line-{{ $i }}-vehicle" name="lines[{{ $i }}][vehicle_id]" class="form-select">
                                        <option value="">—</option>
                                        @foreach ($vehicles as $vehicle)<option value="{{ $vehicle->id }}" @selected((string) old("lines.{$i}.vehicle_id") === (string) $vehicle->id)>{{ $vehicle->displayRegistration() }}</option>@endforeach
                                    </select>
                                </td>
                                <td>
                                    <label for="line-{{ $i }}-memo" class="visually-hidden">Line {{ $i + 1 }} note</label>
                                    <input id="line-{{ $i }}-memo" name="lines[{{ $i }}][memo]" value="{{ old("lines.{$i}.memo") }}" class="form-control">
                                </td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
            <p class="small text-body-secondary mt-2 mb-0">Leave rows you do not need empty. Tag a vehicle so the line counts in that vehicle's profit.</p>
        </div>
        <div class="card-footer d-flex justify-content-end"><x-button type="submit" icon="check">Post entry</x-button></div>
    </form>

    <x-card title="Add an account" style="max-width: 720px">
        <p class="text-body-secondary">For something the list above does not have, for example "Office rent" (expense) or "Loan from Joseph" (liability).</p>
        <form method="POST" action="{{ route('money.ledger-accounts.store') }}" class="row g-2 align-items-end" novalidate>
            @csrf
            <div class="col-sm-6"><x-input name="name" label="Name" required /></div>
            <div class="col-sm-4">
                <x-input name="type" label="Type" type="select" required>
                    @foreach (Account::TYPES as $value => $label)<option value="{{ $value }}" @selected(old('type', 'expense') === $value)>{{ $label }}</option>@endforeach
                </x-input>
            </div>
            <div class="col-sm-2"><div class="mb-3"><x-button type="submit" variant="secondary">Add</x-button></div></div>
        </form>
    </x-card>
</x-layouts::app>
