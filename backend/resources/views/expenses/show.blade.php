@php
    use App\Domain\Expenses\Enums\ExpenseStatus;
    use App\Domain\Expenses\Models\Expense;
    use App\Support\Money;
    $timezone = app(\App\Domain\Tenancy\CurrentOrganization::class)->get()->timezone;
    $status = $expense->status;
@endphp

<x-layouts::app :title="$expense->category->label().' '.Money::format($expense->amount_minor)">
    <div class="page-header">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <h1>{{ $expense->category->label() }} · {{ Money::format($expense->amount_minor) }}</h1>
                <x-status :tone="$status->tone()" :icon="$status->icon()">{{ $status->label() }}</x-status>
            </div>
            <p class="text-body-secondary mb-0 mt-1">{{ $expense->spent_on->format('d M Y') }}@if ($expense->description) · {{ $expense->description }}@endif</p>
        </div>
        @can('expenses.approve')
            @if ($status === ExpenseStatus::Submitted)
                <div class="d-flex flex-wrap gap-2">
                    @if ($expense->paid_by === 'office')
                        <x-button icon="circle-check" data-bs-toggle="modal" data-bs-target="#approve-expense">Approve</x-button>
                    @else
                        <form method="POST" action="{{ route('expenses.approve', $expense) }}">
                            @csrf
                            <x-button type="submit" icon="circle-check">Approve</x-button>
                        </form>
                    @endif
                    <x-button variant="secondary" icon="circle-x" data-bs-toggle="modal" data-bs-target="#reject-expense">Reject</x-button>
                </div>
            @endif
        @endcan
    </div>

    <x-session-status class="mb-4" />
    <x-error-summary class="mb-4" />
    @if ($errors->has('expense'))<div class="alert alert-danger" role="alert">{{ $errors->first('expense') }}</div>@endif
    @if ($status === ExpenseStatus::Rejected)<div class="alert alert-warning" role="status">Rejected: {{ $expense->reject_reason }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-6">
            <x-card title="Details" class="mb-4">
                <dl class="row mb-0">
                    <dt class="col-sm-4 fw-medium text-body-secondary">Paid by</dt><dd class="col-sm-8">{{ Expense::PAID_BY[$expense->paid_by] ?? $expense->paid_by }}</dd>
                    @if ($expense->paidFrom)<dt class="col-sm-4 fw-medium text-body-secondary">Paid from</dt><dd class="col-sm-8">{{ $expense->paidFrom->name }}</dd>@endif
                    <dt class="col-sm-4 fw-medium text-body-secondary">Charge customer</dt><dd class="col-sm-8">{{ $expense->billable ? 'Yes, at actuals' : 'No' }}</dd>
                    @if ($expense->litres)<dt class="col-sm-4 fw-medium text-body-secondary">Litres</dt><dd class="col-sm-8 num">{{ $expense->litres }}</dd>@endif
                    <dt class="col-sm-4 fw-medium text-body-secondary">Vehicle</dt>
                    <dd class="col-sm-8">@if ($expense->vehicle)<a href="{{ route('vehicles.show', $expense->vehicle) }}">{{ $expense->vehicle->displayRegistration() }}</a>@else — @endif</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Duty</dt>
                    <dd class="col-sm-8">@if ($expense->duty)<a href="{{ route('duties.show', $expense->duty) }}">{{ $expense->duty->number }}</a>@if ($expense->duty->booking) · {{ $expense->duty->booking->number }}@endif @else — @endif</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Driver</dt><dd class="col-sm-8">{{ $expense->driver->name ?? '—' }}</dd>
                    <dt class="col-sm-4 fw-medium text-body-secondary">Entered by</dt><dd class="col-sm-8">{{ $expense->submitter->name ?? '—' }} · {{ $expense->created_at->copy()->timezone($timezone)->format('d M Y, H:i') }}</dd>
                    @if ($entry)
                        <dt class="col-sm-4 fw-medium text-body-secondary">In the books</dt>
                        <dd class="col-sm-8">@can('money.view')<a href="{{ route('money.entries.show', $entry) }}">{{ $entry->number }}</a>@else{{ $entry->number }}@endcan</dd>
                    @endif
                    @if ($expense->decided_at)
                        <dt class="col-sm-4 fw-medium text-body-secondary">{{ $status === ExpenseStatus::Approved ? 'Approved by' : 'Rejected by' }}</dt>
                        <dd class="col-sm-8">{{ $expense->decider->name ?? '—' }} · {{ $expense->decided_at->copy()->timezone($timezone)->format('d M Y, H:i') }}</dd>
                    @endif
                </dl>
            </x-card>
            @can('activity.view')
                <x-card title="History"><x-audit-trail :subject="$expense" /></x-card>
            @endcan
        </div>
        <div class="col-lg-6">
            <x-card title="Receipt">
                @forelse ($expense->receipts() as $n => $file)
                    <div @class(['mt-3' => $n > 0])>
                        @if ($file['mime'] === 'application/pdf')
                            <x-button variant="secondary" icon="file-text" :href="route('expenses.receipt', [$expense, $n])" target="_blank" rel="noopener">Open PDF {{ $n + 1 }}</x-button>
                        @else
                            <a href="{{ route('expenses.receipt', [$expense, $n]) }}" target="_blank" rel="noopener">
                                <img src="{{ route('expenses.receipt', [$expense, $n]) }}" alt="Receipt {{ $n + 1 }} for {{ $expense->category->label() }}, {{ Money::format($expense->amount_minor) }}" class="img-fluid rounded border" loading="lazy">
                            </a>
                        @endif
                    </div>
                @empty
                    <x-empty-state title="No receipt" icon="receipt">FASTag tolls and small cash costs often have none.</x-empty-state>
                @endforelse
            </x-card>
        </div>
    </div>

    @can('expenses.approve')
        @if ($status === ExpenseStatus::Submitted && $expense->paid_by === 'office')
            <x-modal id="approve-expense" title="Approve this expense?">
                <form method="POST" action="{{ route('expenses.approve', $expense) }}" id="approve-expense-form" novalidate>
                    @csrf
                    <x-input name="paid_from_account_id" label="Paid from" type="select" required help="The cash, bank or FASTag account the money came out of.">
                        <option value="">Choose…</option>
                        @foreach ($moneyAccounts as $account)
                            <option value="{{ $account->id }}" @selected((string) old('paid_from_account_id', $expense->paid_from_account_id ?? ($expense->category->billableByDefault() ? $moneyAccounts->firstWhere('money_kind', 'wallet')?->id : null)) === (string) $account->id)>{{ $account->name }}</option>
                        @endforeach
                    </x-input>
                </form>
                <x-slot:footer>
                    <x-button variant="secondary" data-bs-dismiss="modal">Cancel</x-button>
                    <x-button type="submit" form="approve-expense-form" icon="circle-check">Approve</x-button>
                </x-slot:footer>
            </x-modal>
        @endif
        <x-modal id="reject-expense" title="Reject this expense?">
            <form method="POST" action="{{ route('expenses.reject', $expense) }}" id="reject-expense-form" novalidate>
                @csrf
                <x-input name="reject_reason" label="Reason" required help="The driver sees this, e.g. Bill amount does not match." />
            </form>
            <x-slot:footer>
                <x-button variant="secondary" data-bs-dismiss="modal">Keep</x-button>
                <x-button type="submit" form="reject-expense-form" variant="danger">Reject expense</x-button>
            </x-slot:footer>
        </x-modal>
    @endcan
</x-layouts::app>
