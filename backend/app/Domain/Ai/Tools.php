<?php

namespace App\Domain\Ai;

use App\Domain\Documents\Documents;
use App\Domain\Documents\Models\Document;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Maintenance\Maintenance;
use App\Domain\Reports\Finance;
use App\Domain\Reports\Statements;
use App\Domain\Telemetry\Insights;
use App\Domain\Tenancy\CurrentOrganization;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * MOVO AI's fixed catalogue of read-only tools. Each wraps a report the pages already use, so the AI's numbers are
 * the report's numbers. A tool is offered only when the asking user holds its permission, and runs in their
 * organisation. Amounts go out in rupees; each result carries the report it came from (traceability).
 */
final class Tools
{
    private const DATE = ['type' => 'string', 'description' => 'YYYY-MM-DD'];

    /** @return array<string, array{permission: string, description: string, properties: array<string, mixed>}> */
    public static function catalogue(): array
    {
        return [
            'profit_and_loss' => ['permission' => 'money.view',
                'description' => 'Income, expenses by account and profit for a period, for the whole business or one vehicle (by registration number).',
                'properties' => ['from' => self::DATE, 'to' => self::DATE, 'vehicle' => ['type' => ['string', 'null'], 'description' => 'Registration number, or null for the whole business']]],
            'profit_by_vehicle' => ['permission' => 'money.view',
                'description' => 'Income, costs, profit, km driven on completed duties and profit per km for each vehicle in a period.',
                'properties' => ['from' => self::DATE, 'to' => self::DATE]],
            'money_position' => ['permission' => 'money.view',
                'description' => 'Today: money in cash, bank and FASTag; what customers owe and have paid in advance; what drivers hold or are owed.',
                'properties' => []],
            'customers_who_owe' => ['permission' => 'money.view',
                'description' => 'Each customer who owes money as of a date, split by age (0–30, 31–60, 61–90, over 90 days).',
                'properties' => ['as_of' => self::DATE]],
            'documents_expiring' => ['permission' => 'documents.view',
                'description' => 'Vehicle and driver documents (insurance, permit, fitness, licence...) expired or expiring within a number of days.',
                'properties' => ['days' => ['type' => 'integer', 'description' => 'Look ahead this many days, 1 to 365']]],
            'services_due' => ['permission' => 'maintenance.view',
                'description' => 'Vehicle services that are overdue or due soon, by km or date.',
                'properties' => []],
            'gps_insights' => ['permission' => 'gps.view',
                'description' => 'Findings from the last four weeks of GPS data: km with no duty, idling, fuel efficiency, over-speeding, long stretches, unused vehicles.',
                'properties' => []],
        ];
    }

    /**
     * Tool definitions for the API, only those the user may use.
     *
     * @return list<array<string, mixed>>
     */
    public static function definitionsFor(User $user): array
    {
        $definitions = [];
        foreach (self::catalogue() as $name => $tool) {
            if ($user->can($tool['permission'])) {
                $definitions[] = ['name' => $name, 'description' => $tool['description'], 'strict' => true, 'inputSchema' => [
                    'type' => 'object', 'properties' => (object) $tool['properties'], 'required' => array_keys($tool['properties']), 'additionalProperties' => false,
                ]];
            }
        }

        return $definitions;
    }

    /**
     * Runs a tool for the user. Throws InvalidArgumentException for bad input or a tool they may not use;
     * the caller sends that back to the model as an error result.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function run(string $name, array $input, User $user): array
    {
        $tool = self::catalogue()[$name] ?? throw new InvalidArgumentException("Unknown tool {$name}.");
        if (! $user->can($tool['permission'])) {
            throw new InvalidArgumentException('Not allowed for this user.');
        }
        $rupees = fn (?int $minor) => $minor === null ? null : round($minor / 100, 2);

        return match ($name) {
            'profit_and_loss' => (function () use ($input, $rupees) {
                [$from, $to] = [self::date($input['from'] ?? null), self::date($input['to'] ?? null)];
                $vehicle = filled($input['vehicle'] ?? null) ? self::vehicle((string) $input['vehicle']) : null;
                $pnl = Statements::profitAndLoss($from, $to, $vehicle?->id);
                $rows = fn (string $type) => array_map(fn ($r) => ['account' => $r['account']->name, 'amount_rupees' => $rupees($r['amount'])], $pnl[$type]);

                return ['data' => ['income' => $rows('income'), 'expenses' => $rows('expense'), 'income_total_rupees' => $rupees($pnl['income_total']),
                    'expense_total_rupees' => $rupees($pnl['expense_total']), 'profit_rupees' => $rupees($pnl['profit'])],
                    'period' => "{$from} to {$to}", 'vehicle' => $vehicle?->displayRegistration(),
                    'notes' => $vehicle ? 'Only entries tagged to this vehicle; general costs are left out.' : null,
                    'report_url' => route('money.pnl', array_filter(['from' => $from, 'to' => $to, 'vehicle' => $vehicle?->id]))];
            })(),
            'profit_by_vehicle' => (function () use ($input, $rupees) {
                [$from, $to] = [self::date($input['from'] ?? null), self::date($input['to'] ?? null)];

                return ['data' => Finance::byVehicle($from, $to)->map(fn ($r) => ['vehicle' => $r['vehicle']?->displayRegistration() ?? 'Not tied to a vehicle',
                    'income_rupees' => $rupees($r['income']), 'costs_rupees' => $rupees($r['costs']), 'profit_rupees' => $rupees($r['profit']),
                    'km' => $r['km'], 'profit_per_km_rupees' => $rupees($r['per_km'])])->values()->all(),
                    'period' => "{$from} to {$to}", 'report_url' => route('money.profit', ['period' => 'custom', 'from' => $from, 'to' => $to])];
            })(),
            'money_position' => ['data' => array_map($rupees, Finance::position()), 'units' => 'rupees',
                'as_of' => app(CurrentOrganization::class)->today()->toDateString(), 'report_url' => route('money.balance-sheet')],
            'customers_who_owe' => (function () use ($input, $rupees) {
                $asOf = self::date($input['as_of'] ?? null);

                return ['data' => array_map(fn ($r) => ['customer' => $r['party']->name, 'total_rupees' => $rupees($r['total']),
                    'by_age_rupees' => array_map($rupees, $r['buckets'])], Statements::ageing($asOf)),
                    'as_of' => $asOf, 'notes' => 'Receipts are matched to the newest invoices first.', 'report_url' => route('money.receivables', ['as_of' => $asOf])];
            })(),
            'documents_expiring' => (function () use ($input) {
                $days = max(1, min(365, (int) ($input['days'] ?? 30)));
                $today = app(CurrentOrganization::class)->today();
                $documents = Documents::ofActiveRecords()->with('documentable')->whereNotNull('expires_on')->where('expires_on', '<=', $today->addDays($days)->toDateString())
                    ->orderBy('expires_on')->limit(100)->get();

                return ['data' => $documents->map(fn (Document $d) => ['document' => $d->label(), 'for' => self::ownerName($d),
                    'expires_on' => $d->expires_on?->toDateString(), 'days_left' => (int) $today->diffInDays($d->expires_on, false)])->all(),
                    'looked_ahead_days' => $days, 'report_url' => route('documents.index')];
            })(),
            'services_due' => ['data' => Maintenance::dueList(app(CurrentOrganization::class)->today())
                ->filter(fn ($r) => $r['status']['state'] !== 'ok')->map(fn ($r) => ['vehicle' => $r['schedule']->vehicle->displayRegistration(),
                    'service' => $r['schedule']->label, 'state' => $r['status']['state'], 'due_km' => $r['status']['due_km'],
                    'due_on' => $r['status']['due_on']?->toDateString(), 'current_km' => $r['current_km']])->values()->all(),
                'report_url' => route('maintenance.index')],
            'gps_insights' => ['data' => array_map(fn ($f) => ['severity' => $f['severity'], 'vehicle' => $f['vehicle'], 'finding' => $f['title'],
                'detail' => $f['detail']], Insights::all()), 'period' => 'last '.Insights::DAYS.' days', 'report_url' => route('insights.index')],
            default => throw new InvalidArgumentException("Tool {$name} is in the catalogue but has no runner."),
        };
    }

    private static function date(mixed $value): string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) || ! strtotime($value)) {
            throw new InvalidArgumentException('Dates must be YYYY-MM-DD.');
        }

        return CarbonImmutable::parse($value)->toDateString();
    }

    private static function vehicle(string $registration): Vehicle
    {
        $plain = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $registration) ?? '');

        return Vehicle::whereRaw("UPPER(REPLACE(REPLACE(registration_no, ' ', ''), '-', '')) = ?", [$plain])->first()
            ?? throw new InvalidArgumentException("No vehicle with registration {$registration}.");
    }

    private static function ownerName(Document $document): string
    {
        $owner = $document->documentable;

        return $owner instanceof Vehicle ? $owner->displayRegistration() : (string) ($owner->name ?? 'the business');
    }
}
