<?php

namespace App\Domain\Ledger;

use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\Income;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Operations\Models\Duty;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Income recorded by hand: booked at once, money account debited, the category's income account credited. */
final class Incomes
{
    /** @param  array{category: string, amount_minor: int, received_on: string, account_id: int, vehicle_id?: int|null, duty_id?: int|null, party_id?: int|null, description?: string|null}  $data */
    public static function record(array $data, ?UploadedFile $receipt, User $by): Income
    {
        $category = MoneyCategory::byKey('income', $data['category']) ?? throw ValidationException::withMessages(['category' => 'Choose what the income is for.']);
        $into = Account::money()->find($data['account_id']) ?? throw ValidationException::withMessages(['account_id' => 'Choose the cash, bank or UPI account it came into.']);
        $income = new Income($data);
        if ($income->duty_id && ! $income->vehicle_id) {
            $income->vehicle_id = Duty::whereKey($income->duty_id)->value('vehicle_id');
        }
        $income->recorded_by = $by->id;
        $path = $receipt ? Images::storeJpeg($receipt, 'orgs/'.app(CurrentOrganization::class)->require().'/income', 2000)[0] : null;
        $income->receipt_path = $path;

        try {
            DB::transaction(function () use ($income, $category, $into, $by) {
                $income->save();
                $dimensions = ['vehicle_id' => $income->vehicle_id, 'duty_id' => $income->duty_id, 'party_id' => $income->party_id,
                    'booking_id' => $income->duty_id ? Duty::whereKey($income->duty_id)->value('booking_id') : null];
                Ledger::post("income:{$income->id}", $income->received_on->toDateString(), $category->name.($income->description ? ": {$income->description}" : ''), [
                    ['account' => $into, 'debit' => $income->amount_minor, 'memo' => $income->description, ...$dimensions],
                    ['account' => $category->account, 'credit' => $income->amount_minor, 'memo' => $income->description, ...$dimensions],
                ], $income, $by);
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);   // no orphan file
            }
            throw $e;
        }

        return $income;
    }

    /** Taken back (entered twice, wrong amount): the entry is reversed today and the record kept, marked removed. */
    public static function void(Income $income, User $by): void
    {
        DB::transaction(function () use ($income, $by) {
            $locked = Income::lockForUpdate()->findOrFail($income->id);
            if ($locked->voided_at) {
                return;
            }
            $entry = JournalEntry::where('source_type', $income->getMorphClass())->where('source_id', $income->id)->whereNull('reversal_of_id')->first();
            if ($entry) {
                Ledger::reverse($entry, app(CurrentOrganization::class)->today()->toDateString(), 'Income removed: '.$income->categoryName(), $by);
            }
            $income->forceFill(['voided_at' => now()])->save();
        });
    }
}
