<?php

namespace App\Domain\Ledger\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Incomes;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\Income;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Reports\Finance;
use App\Domain\Reports\Statements;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Income and expense categories, income recorded by hand, and the report by category. */
class MoneyCategoryController
{
    public function __construct(private CurrentOrganization $current) {}

    public function index(): View
    {
        return view('money.categories', ['categories' => MoneyCategory::listed()->load('account')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(MoneyCategory::TYPES))],
            'name' => ['required', 'string', 'max:100'],
        ]);
        $this->ensureFree($data['name'], $data['type']);
        // Its own line in the books; one of the same name and type already there is used as it is.
        $account = Account::where('type', $data['type'])->where('name', $data['name'])->first() ?? $this->newAccount($data['name'], $data['type']);
        $key = Str::slug($data['name']) ?: 'category';
        $taken = MoneyCategory::listed($data['type'])->pluck('key');
        for ($n = 2; $taken->contains($key); $n++) {
            $key = Str::slug($data['name']).'-'.$n;
        }
        MoneyCategory::create(['type' => $data['type'], 'key' => $key, 'name' => $data['name'], 'account_id' => $account->id]);

        return to_route('money.categories')->with('status', "{$data['name']} added.");
    }

    public function update(Request $request, MoneyCategory $moneyCategory): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'max:100']])['name'];
        $this->ensureFree($name, $moneyCategory->type, $moneyCategory);
        $account = $moneyCategory->account;
        // Its own account is renamed with it; a shared or built-in one (Toll and parking) keeps its name.
        if ($account->system_key === null && $account->name !== $name && MoneyCategory::where('account_id', $account->id)->count() === 1
            && ! Account::where('name', $name)->whereKeyNot($account->id)->exists()) {
            $account->update(['name' => $name]);
        }
        $moneyCategory->name = $name;
        $moneyCategory->archived_at = $request->boolean('archived') ? ($moneyCategory->archived_at ?? now()) : null;
        $moneyCategory->save();

        return to_route('money.categories')->with('status', "{$name} saved.");
    }

    public function incomes(): View
    {
        return view('money.incomes', ['incomes' => Income::with(['account', 'vehicle', 'duty', 'party'])->latest('received_on')->latest('id')->paginate(30)]);
    }

    public function createIncome(Request $request): View
    {
        return view('money.income-form', [
            'moneyAccounts' => Account::money()->get(),
            'vehicles' => Vehicle::whereNull('archived_at')->orderBy('registration_no')->get(),
            'duties' => Duty::with('vehicle')->where('planned_start_at', '>=', now()->subDays(60))->where('status', '!=', 'cancelled')->orderByDesc('planned_start_at')->limit(50)->get(),
            'parties' => Party::whereNull('archived_at')->orderBy('name')->limit(500)->get(),
            'duty' => $request->integer('duty') ?: null,
        ]);
    }

    public function storeIncome(Request $request): RedirectResponse
    {
        $organization = $this->current->require();
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys(MoneyCategory::options('income')))],
            'amount' => ['required', 'string', 'max:20'],
            'received_on' => ['required', 'date', 'before_or_equal:'.$this->current->today()->toDateString()],
            'account_id' => ['required', Rule::exists('accounts', 'id')->where('organization_id', $organization)->whereNotNull('money_kind')],
            'vehicle_id' => ['nullable', Rule::exists('vehicles', 'id')->where('organization_id', $organization)],
            'duty_id' => ['nullable', Rule::exists('duties', 'id')->where('organization_id', $organization)],
            'party_id' => ['nullable', Rule::exists('parties', 'id')->where('organization_id', $organization)],
            'description' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ], ['category.*' => 'Choose what the income is for.', 'account_id.required' => 'Choose the cash, bank or UPI account it came into.',
            'received_on.before_or_equal' => 'The date cannot be in the future.']);
        $amount = Money::toMinor($data['amount']) ?: throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 1500.']);

        $income = Incomes::record(['amount_minor' => $amount, ...Arr::except($data, ['amount', 'receipt'])], $request->file('receipt'), $request->user());

        return to_route('money.incomes')->with('status', "{$income->categoryName()} ".Money::format($amount).' recorded.');
    }

    public function voidIncome(Request $request, Income $income): RedirectResponse
    {
        Incomes::void($income, $request->user());

        return to_route('money.incomes')->with('status', 'Removed. Its entry in the books is reversed.');
    }

    public function incomeReceipt(Income $income): StreamedResponse
    {
        abort_unless($income->receipt_path !== null, 404);

        return Storage::disk('local')->response($income->receipt_path, null, ['Cache-Control' => 'private, max-age=86400']);
    }

    /** Income and expenses by category for a period, a vehicle or a driver; CSV for a spreadsheet. */
    public function report(Request $request): View|StreamedResponse
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        [$defaultFrom, $defaultTo] = Finance::financialYear();
        $from = $request->input('from') ?? $defaultFrom;
        $to = $request->input('to') ?? $defaultTo;
        $vehicle = Vehicle::find($request->integer('vehicle') ?: null);
        $driver = Driver::find($request->integer('driver') ?: null);
        $report = Statements::byCategory($from, $to, $vehicle?->id, $driver?->id);

        if ($request->query('format') === 'csv' && $request->user()->can('data.export')) {
            return response()->streamDownload(function () use ($report) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads ₹ and Malayalam names
                fputcsv($out, ['Type', 'Category', 'Amount']);
                $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;   // no spreadsheet formulas
                foreach (['income' => 'Income', 'expense' => 'Expense'] as $type => $label) {
                    foreach ($report[$type] as $row) {
                        fputcsv($out, [$label, $safe($row['label']), Money::toInput($row['amount'])]);
                    }
                }
                fputcsv($out, ['', 'Profit', Money::toInput($report['profit'])]);
                fclose($out);
            }, "by-category-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('money.by-category', ['from' => $from, 'to' => $to, 'report' => $report, 'vehicle' => $vehicle, 'driver' => $driver,
            'vehicles' => Vehicle::orderBy('registration_no')->get(), 'drivers' => Driver::ours()->orderBy('name')->get()]);
    }

    private function ensureFree(string $name, string $type, ?MoneyCategory $except = null): void
    {
        $clash = MoneyCategory::listed($type)->first(fn (MoneyCategory $c) => $c->id !== $except?->id && mb_strtolower($c->name) === mb_strtolower(trim($name)));
        if ($clash) {
            throw ValidationException::withMessages(['name' => "There is already a category called {$clash->name}."]);
        }
    }

    private function newAccount(string $name, string $type): Account
    {
        if (Account::where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => 'An account with this name is already in the books under another type. Use another name.']);
        }

        return Ledger::addAccount($name, $type);
    }
}
