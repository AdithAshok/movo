<?php

namespace App\Domain\Reports\Http;

use App\Domain\Reports\Finance;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profit by vehicle or by duty for a period, on screen or as CSV. */
class ProfitController
{
    public function __construct(private CurrentOrganization $current) {}

    public function __invoke(Request $request): View|StreamedResponse
    {
        [$from, $to, $period] = $this->period($request);
        $view = $request->query('view') === 'duty' ? 'duty' : 'vehicle';
        $rows = $view === 'duty' ? Finance::byDuty($from, $to) : Finance::byVehicle($from, $to);

        if ($request->query('format') === 'csv' && $request->user()->can('data.export')) {
            return $this->csv($rows, $view, $from, $to);
        }

        return view('money.profit', ['rows' => $rows, 'view' => $view, 'from' => $from, 'to' => $to, 'period' => $period, 'summary' => Finance::summary($from, $to)]);
    }

    /** @return array{string, string, string} from, to, preset name */
    private function period(Request $request): array
    {
        $today = $this->current->today();
        $preset = (string) $request->query('period', 'month');
        [$fyFrom, $fyTo] = Finance::financialYear();

        return match ($preset) {
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth()->toDateString(), $today->subMonthNoOverflow()->endOfMonth()->toDateString(), $preset],
            'fy' => [$fyFrom, $fyTo, $preset],
            'custom' => [
                $request->date('from')?->toDateString() ?? $today->startOfMonth()->toDateString(),
                $request->date('to')?->toDateString() ?? $today->toDateString(),
                $preset,
            ],
            default => [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString(), 'month'],
        };
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    private function csv(iterable $rows, string $view, string $from, string $to): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows, $view) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads ₹ and Malayalam names correctly
            fputcsv($out, $view === 'duty' ? ['Duty', 'Date', 'Customer', 'Vehicle', 'Km', 'Income', 'Costs', 'Profit'] : ['Vehicle', 'Km', 'Income', 'Costs', 'Profit', 'Profit per km']);
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && ! is_numeric($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, $view === 'duty'
                    ? [$row['duty']->number ?? 'Not linked to a duty', $row['duty']?->planned_start_at->toDateString(), $row['duty']?->booking?->customer?->name,
                        $row['duty']?->vehicle?->displayRegistration(), $row['km'], Money::toInput($row['income']), Money::toInput($row['costs']), Money::toInput($row['profit'])]
                    : [$row['vehicle']?->displayRegistration() ?? 'Not linked to a vehicle', $row['km'], Money::toInput($row['income']), Money::toInput($row['costs']),
                        Money::toInput($row['profit']), $row['per_km'] !== null ? Money::toInput($row['per_km']) : '']));
            }
            fclose($out);
        }, "profit-by-{$view}-{$from}-to-{$to}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
