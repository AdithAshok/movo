<?php

namespace App\Domain\Expenses\Http;

use App\Domain\Expenses\Expenses;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Models\Account;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExpenseController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('expenses.index');
    }

    public function create(Request $request): View
    {
        $duty = $request->integer('duty') ? Duty::find($request->integer('duty')) : null;

        return view('expenses.create', [
            'duty' => $duty,
            'vehicles' => Vehicle::whereNull('archived_at')->orderBy('registration_no')->get(),
            'drivers' => Driver::ours()->whereNull('archived_at')->orderBy('name')->get(),
            'moneyAccounts' => Account::money()->get(),
            'duties' => Duty::with('vehicle')->where('planned_start_at', '>=', now()->subDays(60))
                ->where('status', '!=', 'cancelled')->orderByDesc('planned_start_at')->limit(50)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $organization = $this->current->require();
        $data = $request->validate([
            ...Expenses::rules(),
            'spent_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'billable' => ['boolean'],
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->where('organization_id', $organization)],
            'driver_id' => ['nullable', Rule::exists('drivers', 'id')->where('organization_id', $organization)],
            'duty_id' => ['nullable', Rule::exists('duties', 'id')->where('organization_id', $organization)],
        ], Expenses::messages() + ['spent_on.before_or_equal' => 'The date cannot be in the future.']);

        // A duty fixes the vehicle and driver: they are the duty's, whatever was picked.
        if ($duty = isset($data['duty_id']) ? Duty::find($data['duty_id']) : null) {
            $data['vehicle_id'] = $duty->vehicle_id;
            $data['driver_id'] = $duty->driver_id;
        }
        $data['billable'] = $request->boolean('billable');
        if ($data['paid_by'] === 'driver' && empty($data['driver_id'])) {
            throw ValidationException::withMessages(['driver_id' => 'Choose the driver who paid, so it is repaid in their settlement.']);
        }

        $expense = Expenses::record($data, $request->file('receipt'), $request->user(), $request->user()->can('expenses.approve'));

        return $duty
            ? to_route('duties.show', $duty)->with('status', 'Expense recorded.')
            : to_route('expenses.show', $expense)->with('status', 'Expense recorded.');
    }

    public function show(Expense $expense): View
    {
        return view('expenses.show', [
            'expense' => $expense->load(['vehicle', 'driver', 'duty.booking', 'submitter', 'decider', 'paidFrom']),
            'moneyAccounts' => Account::money()->get(),
            'entry' => Expenses::entry($expense),
        ]);
    }

    /** The office corrects the amount, category, who paid or the date; an approved expense is re-booked. */
    public function update(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate([
            ...collect(Expenses::rules($expense->category))->except(['receipt', 'receipt.*'])->all(),
            'spent_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'billable' => ['boolean'],
        ], Expenses::messages() + ['spent_on.before_or_equal' => 'The date cannot be in the future.']);
        $data['billable'] = $request->boolean('billable');
        if ($data['paid_by'] === 'driver' && ! $expense->driver_id) {
            throw ValidationException::withMessages(['paid_by' => 'This expense has no driver to repay. Choose office paid.']);
        }
        Expenses::change($expense, $data, $request->user());

        return back()->with('status', 'Expense changed.');
    }

    public function receipt(Expense $expense, int $file = 0): StreamedResponse
    {
        $receipt = $expense->receipts()[$file] ?? abort(404);

        return Storage::disk('local')->response($receipt['path'], null, ['Cache-Control' => 'private, max-age=86400']);
    }

    public function approve(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['paid_from_account_id' => ['nullable', Rule::exists('accounts', 'id')
            ->where('organization_id', $this->current->require())->whereNotNull('money_kind')]]);
        Expenses::approve($expense, $request->user(), isset($data['paid_from_account_id']) ? (int) $data['paid_from_account_id'] : null);

        return back()->with('status', 'Expense approved.');
    }

    public function reject(Request $request, Expense $expense): RedirectResponse
    {
        $data = $request->validate(['reject_reason' => ['required', 'string', 'max:255']], ['reject_reason.required' => 'Tell the driver why, so they can fix it.']);
        Expenses::reject($expense, $data['reject_reason'], $request->user());

        return back()->with('status', 'Expense rejected.');
    }
}
