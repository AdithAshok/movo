<?php

namespace App\Domain\Reports\Http;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Parties\Models\Party;
use App\Domain\Reports\Finance;
use App\Domain\Reports\Statements;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profit and loss, balance sheet, receivables ageing and a customer's statement. Printable pages. */
class StatementController
{
    public function __construct(private CurrentOrganization $current) {}

    public function profitAndLoss(Request $request): View
    {
        [$from, $to] = $this->period($request);
        $vehicles = Vehicle::orderBy('registration_no')->get();
        $vehicle = $vehicles->find($request->integer('vehicle') ?: null);

        return view('money.profit-and-loss', [
            'from' => $from, 'to' => $to, 'vehicles' => $vehicles, 'vehicle' => $vehicle,
            'pnl' => Statements::profitAndLoss($from, $to, $vehicle?->id),
        ]);
    }

    public function balanceSheet(Request $request): View
    {
        $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d']]);
        $asOf = $request->input('as_of') ?? $this->current->today()->toDateString();

        return view('money.balance-sheet', ['asOf' => $asOf, 'sheet' => Statements::balanceSheet($asOf)]);
    }

    public function ageing(Request $request): View
    {
        $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d']]);
        $asOf = $request->input('as_of') ?? $this->current->today()->toDateString();

        return view('money.receivables', ['asOf' => $asOf, 'rows' => Statements::ageing($asOf)]);
    }

    public function customer(Request $request, Party $party): View
    {
        [$from, $to] = $this->period($request);

        return view('money.statement', ['party' => $party, 'from' => $from, 'to' => $to, 'statement' => Statements::customer($party, $from, $to)]);
    }

    /** Every entry of a period with its lines (the day book), on screen or as CSV for the accountant. */
    public function dayBook(Request $request): View|StreamedResponse
    {
        [$from, $to] = $this->period($request, month: true);
        $query = JournalEntry::with(['lines.account', 'lines.vehicle', 'lines.party', 'lines.driver'])
            ->whereBetween('entry_date', [$from, $to])->orderBy('entry_date')->orderBy('id');

        if ($request->query('format') === 'csv' && $request->user()->can('data.export')) {
            return response()->streamDownload(function () use ($query) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads ₹ and Malayalam names
                fputcsv($out, ['Date', 'Entry', 'Narration', 'Account code', 'Account', 'Debit', 'Credit', 'Vehicle', 'Customer', 'Driver', 'Note']);
                $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v;   // no spreadsheet formulas
                $query->chunk(200, function ($entries) use ($out, $safe) {
                    foreach ($entries as $entry) {
                        foreach ($entry->lines as $line) {
                            fputcsv($out, array_map($safe, [$entry->entry_date->toDateString(), $entry->number, $entry->narration, $line->account->code, $line->account->name,
                                $line->debit_minor ? Money::toInput($line->debit_minor) : '', $line->credit_minor ? Money::toInput($line->credit_minor) : '',
                                $line->vehicle?->displayRegistration(), $line->party?->name, $line->driver?->name, $line->memo]));
                        }
                    }
                });
                fclose($out);
            }, "day-book-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('money.day-book', ['from' => $from, 'to' => $to, 'entries' => $query->paginate(50)->withQueryString()]);
    }

    /** @return array{string, string} the requested dates, else this financial year */
    private function period(Request $request, bool $month = false): array
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $today = $this->current->today();
        [$defaultFrom, $defaultTo] = $month ? [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()] : Finance::financialYear();

        return [$request->input('from') ?? $defaultFrom, $request->input('to') ?? $defaultTo];
    }
}
