<?php

namespace App\Domain\Ledger;

use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\JournalLine;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Money;
use App\Support\Numbers;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * The only way money enters the books. Every rule that keeps the ledger trustworthy is checked
 * here, in one place:
 *  - at least two lines, each with exactly one positive side, debits equal credits;
 *  - accounts are this organisation's and active;
 *  - nothing is dated before the books start;
 *  - the same event (idempotency key) posts once, even when two requests race;
 *  - the gapless JV number is taken in the same transaction.
 * Entries are never changed afterwards; reverse() posts the mirror image.
 */
final class Ledger
{
    /**
     * @param  list<array{account: Account|string, debit?: int, credit?: int, memo?: string|null, vehicle_id?: int|null, duty_id?: int|null, booking_id?: int|null, party_id?: int|null, driver_id?: int|null}>  $lines
     *                                                                                                                                                                                                                   account is an Account or a system_key from config/ledger.php
     */
    public static function post(string $key, string $date, string $narration, array $lines, ?Model $source = null, ?User $by = null): JournalEntry
    {
        return self::write($key, $date, $narration, $lines, $source, $by, null);
    }

    /** Post the mirror image of $entry (each entry can be reversed once). */
    public static function reverse(JournalEntry $entry, string $date, string $narration, ?User $by = null): JournalEntry
    {
        if ($entry->reversal_of_id) {
            throw ValidationException::withMessages(['entry' => 'A reversal cannot itself be reversed; post a new entry instead.']);
        }
        $lines = $entry->lines()->with('account')->get()->map(fn (JournalLine $l) => [
            'account' => $l->account, 'debit' => $l->credit_minor, 'credit' => $l->debit_minor, 'memo' => $l->memo,
            ...collect($l->only(JournalLine::DIMENSIONS))->all(),
        ])->all();

        return self::write("reverse:{$entry->id}", $date, $narration, $lines, $entry->source_type ? $entry->loadMissing('source')->source : null, $by, $entry->id);
    }

    /** @param  list<array<string, mixed>>  $lines */
    private static function write(string $key, string $date, string $narration, array $lines, ?Model $source, ?User $by, ?int $reversalOf): JournalEntry
    {
        if ($existing = JournalEntry::where('idempotency_key', $key)->first()) {
            return $existing;
        }

        $rows = self::validated($lines);
        self::ensureOpen($date);

        try {
            return DB::transaction(function () use ($key, $date, $narration, $rows, $source, $by, $reversalOf) {
                $entry = JournalEntry::create([
                    'number' => Numbers::next('JV', CarbonImmutable::parse($date)),
                    'entry_date' => $date,
                    'narration' => $narration,
                    'source_type' => $source?->getMorphClass(),
                    'source_id' => $source?->getKey(),
                    'idempotency_key' => $key,
                    'reversal_of_id' => $reversalOf,
                    'posted_by' => $by?->id,
                ]);
                foreach ($rows as $row) {
                    JournalLine::create(['journal_entry_id' => $entry->id, ...$row]);
                }

                return $entry;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Another request posted the same event a moment earlier: that entry is the answer.
            return JournalEntry::where('idempotency_key', $key)->first() ?? throw $e;
        }
    }

    /** A system account, created in this organisation the first time it is needed. */
    public static function account(string $systemKey): Account
    {
        if ($account = Account::where('system_key', $systemKey)->first()) {
            return $account;
        }
        [$code, $name, $type] = config("ledger.system.{$systemKey}") ?? throw new InvalidArgumentException("Unknown system account [{$systemKey}].");
        try {
            return Account::create(['code' => $code, 'name' => $name, 'type' => $type, 'system_key' => $systemKey]);
        } catch (UniqueConstraintViolationException) {
            return Account::where('system_key', $systemKey)->firstOrFail();
        }
    }

    /** An account the business adds itself, with the next free code in its type's range. */
    public static function addAccount(string $name, string $type): Account
    {
        [$low, $high] = config("ledger.custom_codes.{$type}");

        return DB::transaction(function () use ($name, $type, $low, $high) {
            $last = Account::whereBetween('code', [(string) $low, (string) $high])->whereRaw('CHAR_LENGTH(code) = ?', [strlen((string) $low)])->lockForUpdate()->max('code');
            $code = $last ? (int) $last + 1 : $low;
            if ($code > $high) {
                throw ValidationException::withMessages(['name' => 'No codes left for this type of account.']);
            }

            return Account::create(['code' => (string) $code, 'name' => $name, 'type' => $type]);
        });
    }

    /** The date the books start (opening balances are dated then), or null before it is set. */
    public static function booksStart(): ?string
    {
        return app(CurrentOrganization::class)->get()->settings['books_start_on'] ?? null;
    }

    /**
     * Debit and credit totals per account, up to and including $asOf (from $from, for one vehicle, when given).
     *
     * @return array<int, array{debits: int, credits: int}> keyed by account id
     */
    public static function totals(?string $asOf = null, ?string $from = null, ?int $vehicleId = null): array
    {
        return JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->when($asOf, fn ($q) => $q->where('journal_entries.entry_date', '<=', $asOf))
            ->when($from, fn ($q) => $q->where('journal_entries.entry_date', '>=', $from))
            ->when($vehicleId, fn ($q) => $q->where('journal_lines.vehicle_id', $vehicleId))
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id, SUM(journal_lines.debit_minor) AS debits, SUM(journal_lines.credit_minor) AS credits')
            ->toBase()->get()
            ->mapWithKeys(fn ($r) => [(int) $r->account_id => ['debits' => (int) $r->debits, 'credits' => (int) $r->credits]])
            ->all();
    }

    public static function balance(Account $account, ?string $asOf = null): int
    {
        $t = self::totals($asOf)[$account->id] ?? ['debits' => 0, 'credits' => 0];

        return $account->balanceFrom($t['debits'], $t['credits']);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>> rows ready for journal_lines
     */
    private static function validated(array $lines): array
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal entry needs at least two lines.');
        }
        $rows = [];
        $debits = $credits = 0;
        foreach ($lines as $line) {
            $debit = (int) ($line['debit'] ?? 0);
            $credit = (int) ($line['credit'] ?? 0);
            if ($debit < 0 || $credit < 0 || ($debit > 0) === ($credit > 0)) {
                throw new InvalidArgumentException('Each journal line needs exactly one positive side.');
            }
            $account = is_string($line['account']) ? self::account($line['account']) : Account::find($line['account']->id);
            if (! $account || ! $account->is_active) {
                throw new InvalidArgumentException('Journal lines must use active accounts of this organisation.');
            }
            $debits += $debit;
            $credits += $credit;
            $rows[] = [
                'account_id' => $account->id, 'debit_minor' => $debit, 'credit_minor' => $credit, 'memo' => $line['memo'] ?? null,
                ...collect($line)->only(JournalLine::DIMENSIONS)->all(),
            ];
        }
        if ($debits !== $credits) {
            throw new InvalidArgumentException('Journal entry does not balance: debits '.Money::format($debits).', credits '.Money::format($credits).'.');
        }

        return $rows;
    }

    private static function ensureOpen(string $date): void
    {
        $start = self::booksStart();
        if ($start && $date < $start) {
            throw ValidationException::withMessages(['date' => 'The books start on '.CarbonImmutable::parse($start)->format('d M Y').'; nothing can be dated before that.']);
        }
        $locked = self::closedUntil();
        if ($locked && $date <= $locked) {
            throw ValidationException::withMessages(['date' => 'The books are closed up to '.CarbonImmutable::parse($locked)->format('d M Y')
                .'. Date it later, or ask someone who manages money to reopen that period (Money accounts).']);
        }
    }

    /** Entries dated on or before this day are refused (a closed period); null when nothing is closed. */
    public static function closedUntil(): ?string
    {
        return app(CurrentOrganization::class)->get()->settings['books_closed_until'] ?? null;
    }
}
