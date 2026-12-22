<?php

namespace App\Domain\Ledger;

use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Operations\Enums\DutyStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\CurrentOrganization;
use Illuminate\Validation\ValidationException;

/**
 * Each driver's running account with the office, kept on the "drivers" ledger account with the
 * driver as a dimension. It grows when the driver collects customer money (they owe it) and shrinks
 * when they earn trip pay or pay costs from their pocket (the office owes them). Positive balance:
 * the driver holds office money; negative: the office owes the driver.
 */
final class DriverAccounts
{
    /**
     * Book the duty's trip pay as owed to the driver, once the duty is completed. Called on completion
     * and whenever the pay changes: a different amount reverses the old entry and posts the new one.
     */
    public static function syncPay(Duty $duty, ?User $by): void
    {
        if ($duty->status !== DutyStatus::Completed) {
            return;
        }
        $entries = JournalEntry::where('source_type', $duty->getMorphClass())->where('source_id', $duty->id)
            ->where('idempotency_key', 'like', 'driver_pay:%')->orderBy('id')->get();
        $current = $entries->first(fn (JournalEntry $e) => ! JournalEntry::where('reversal_of_id', $e->id)->exists());
        $posted = $current ? (int) $current->lines()->sum('debit_minor') : 0;
        $wanted = (int) $duty->driver_pay_minor;
        if ($posted === $wanted) {
            return;
        }

        $today = app(CurrentOrganization::class)->today()->toDateString();
        $driver = Driver::findOrFail($duty->driver_id);
        if ($current) {
            Ledger::reverse($current, $today, "Driver pay changed: {$duty->number}", $by);
        }
        if ($wanted > 0) {
            $timezone = app(CurrentOrganization::class)->get()->timezone;
            $date = $current ? $today : ($duty->actual_end_at?->copy()->timezone($timezone)->toDateString() ?? $today);
            $dimensions = ['driver_id' => $duty->driver_id, 'duty_id' => $duty->id, 'vehicle_id' => $duty->vehicle_id, 'booking_id' => $duty->booking_id];
            Ledger::post('driver_pay:'.$duty->id.':'.($entries->count() + 1), $date, "Trip pay: {$duty->number} ({$driver->name})", [
                ['account' => 'driver_pay', 'debit' => $wanted, ...$dimensions],
                ['account' => 'drivers', 'credit' => $wanted, ...$dimensions],
            ], $duty, $by);
        }
    }

    /**
     * Money between the office and the driver: 'pay' (office pays out: trip pay or an advance) or
     * 'receive' (driver hands over collected cash or returns an advance). $token makes a double submit post once.
     * With $duty the money counts in that trip's account (an advance for the trip, or settling it).
     */
    public static function move(Driver $driver, string $direction, int $amount, Account $account, string $date, ?string $note, string $token, User $by, ?Duty $duty = null): JournalEntry
    {
        if ($account->money_kind === null || $amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount and a money account.']);
        }
        if ($duty && $duty->driver_id !== $driver->id) {
            throw ValidationException::withMessages(['duty_id' => 'This trip has another driver.']);
        }
        $pay = $direction === 'pay';
        $note = $duty ? trim($duty->number.' '.($note ?? '')) : $note;
        $narration = ($pay ? "Paid to {$driver->name}" : "Received from {$driver->name}").($note ? ": {$note}" : '');
        $dimensions = ['driver_id' => $driver->id, 'duty_id' => $duty?->id, 'booking_id' => $duty?->booking_id, 'vehicle_id' => $duty?->vehicle_id];

        return Ledger::post("driver:{$token}", $date, $narration, [
            ['account' => 'drivers', $pay ? 'debit' : 'credit' => $amount, 'memo' => $note, ...$dimensions],
            ['account' => $account, $pay ? 'credit' : 'debit' => $amount, 'memo' => $note, ...$dimensions],
        ], $driver, $by);
    }

    public static function balance(Driver $driver): int
    {
        return self::balances([$driver->id])[$driver->id] ?? 0;
    }

    /**
     * @param  list<int>|null  $driverIds  null for every driver with entries
     * @return array<int, int> driver id => balance (positive: driver owes the office)
     */
    public static function balances(?array $driverIds = null): array
    {
        return JournalLine::where('account_id', Ledger::account('drivers')->id)->whereNotNull('driver_id')
            ->when($driverIds !== null, fn ($q) => $q->whereIn('driver_id', $driverIds))
            ->groupBy('driver_id')->selectRaw('driver_id, SUM(CAST(debit_minor AS SIGNED) - CAST(credit_minor AS SIGNED)) AS balance')
            ->toBase()->pluck('balance', 'driver_id')->map(fn ($b) => (int) $b)->all();
    }
}
