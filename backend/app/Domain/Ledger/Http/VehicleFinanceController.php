<?php

namespace App\Domain\Ledger\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\VehicleFinance;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\ValidationException;

/** The vehicle page's "Cost and loan" card: putting the vehicle in the books, paying EMIs, yearly depreciation. */
class VehicleFinanceController
{
    public function __construct(private CurrentOrganization $current) {}

    public function store(Request $request, Vehicle $vehicle): RedirectResponse
    {
        abort_if(VehicleFinance::inBooks($vehicle), 409, 'This vehicle is already in the books.');
        $data = $request->validate([
            'bought_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->current->today()->toDateString()],
            'value' => ['required', 'string', 'max:20'],
            'loan' => ['nullable', 'string', 'max:20'],
            'paid_from' => ['nullable', $this->moneyAccount()],
            'loan_lender' => ['nullable', 'string', 'max:100'],
            'loan_rate' => ['nullable', 'numeric', 'between:0,40'],
            'loan_emi' => ['nullable', 'string', 'max:20'],
            'depreciation_rate' => ['required', 'numeric', 'between:0,100'],
        ]);
        $value = $this->money($data['value'], 'value') ?? throw ValidationException::withMessages(['value' => 'Enter the value in rupees.']);
        $loan = $this->money($data['loan'] ?? null, 'loan') ?? 0;

        $vehicle->forceFill([
            'purchase_date' => $data['bought_on'], 'purchase_price_minor' => $vehicle->purchase_price_minor ?? $value,
            'loan_lender' => $loan ? ($data['loan_lender'] ?? null) : null, 'loan_rate' => $loan ? ($data['loan_rate'] ?? null) : null,
            'loan_emi_minor' => $loan ? $this->money($data['loan_emi'] ?? null, 'loan_emi') : null, 'depreciation_rate' => $data['depreciation_rate'],
        ]);
        $paidFrom = isset($data['paid_from']) ? Account::findOrFail($data['paid_from']) : null;
        VehicleFinance::putInBooks($vehicle, $value, $loan, $data['bought_on'], $paidFrom, $request->user());
        $vehicle->save();

        return to_route('vehicles.show', $vehicle)->with('status', "{$vehicle->displayRegistration()} is in the books.");
    }

    public function emi(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'uuid'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->current->today()->toDateString()],
            'amount' => ['required', 'string', 'max:20'],
            'interest' => ['required', 'string', 'max:20'],
            'paid_from' => ['required', $this->moneyAccount()],
        ]);
        $amount = $this->money($data['amount'], 'amount') ?? throw ValidationException::withMessages(['amount' => 'Enter the EMI paid.']);
        $interest = $this->money($data['interest'], 'interest', allowZero: true) ?? 0;
        VehicleFinance::payEmi($vehicle, $amount, $interest, Account::findOrFail($data['paid_from']), $data['paid_on'], $data['token'], $request->user());

        return to_route('vehicles.show', $vehicle)->with('status', 'EMI of '.Money::format($amount).' recorded: '.Money::format($interest).' interest, '.Money::format($amount - $interest).' paid back.');
    }

    public function depreciate(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $fyStart = VehicleFinance::lastEndedYear() ?? abort(422, 'No financial year has ended since the books started.');
        $entry = VehicleFinance::postDepreciation($vehicle, $fyStart, $request->user());

        return to_route('vehicles.show', $vehicle)->with('status', "Depreciation posted ({$entry->number}).");
    }

    private function moneyAccount(): Exists
    {
        return Rule::exists('accounts', 'id')->where('organization_id', $this->current->require())->whereNotNull('money_kind');
    }

    private function money(?string $input, string $field, bool $allowZero = false): ?int
    {
        if (blank($input)) {
            return null;
        }
        $minor = Money::toMinor($input);
        if ($minor === null || $minor < 0 || (! $allowZero && $minor === 0)) {
            throw ValidationException::withMessages([$field => 'Enter an amount in rupees, for example 25000.']);
        }

        return $minor;
    }
}
