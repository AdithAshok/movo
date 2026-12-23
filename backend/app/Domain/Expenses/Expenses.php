<?php

namespace App\Domain\Expenses;

use App\Domain\Expenses\Enums\ExpenseCategory;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Push;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\JournalEntry;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use App\Support\Money;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Recording expenses and the approve / reject decision. */
final class Expenses
{
    /**
     * Validation rules shared by the office form and the driver's phone form. $keep: the expense's own
     * category when it is being corrected, still allowed if it has since been hidden.
     *
     * @return array<string, mixed>
     */
    public static function rules(?string $keep = null): array
    {
        return [
            'category' => ['required', Rule::in(array_keys(MoneyCategory::options('expense', $keep)))],
            'amount' => ['required', 'string', 'max:20'],
            'litres' => ['nullable', 'numeric', 'between:0.1,999'],
            'full_tank' => ['boolean'],
            'paid_by' => ['required', Rule::in(array_keys(Expense::PAID_BY))],
            'paid_from_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('organization_id', app(CurrentOrganization::class)->require())->whereNotNull('money_kind')],
            'description' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'array', 'max:5'],
            'receipt.*' => ['file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240', function (string $attribute, mixed $file, Closure $fail) {
                if ($file instanceof UploadedFile && $file->getMimeType() !== 'application/pdf' && Images::tooLarge($file)) {
                    $fail('This photo is too large. Use the camera\'s normal mode.');
                }
            }],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'amount.required' => 'Enter the amount.',
            'receipt.max' => 'Up to 5 files for one bill.',
            'receipt.*.mimes' => 'Attach photos or PDFs of the bill.',
            'receipt.*.max' => 'Each file must be under 10 MB.',
        ];
    }

    /**
     * $data holds validated input plus spent_on and vehicle_id / duty_id / driver_id. An approver
     * recording it themselves approves it in the same step: there is nobody else to wait for.
     *
     * @param  array<string, mixed>  $data
     * @param  UploadedFile|list<UploadedFile>|null  $receipts  the bill: one file or several pages/photos
     */
    public static function record(array $data, UploadedFile|array|null $receipts, User $by, bool $approve = false): Expense
    {
        $amount = Money::toMinor($data['amount']);
        if (! $amount) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 1250 or 1250.50.']);
        }
        $category = $data['category'];
        $fuel = $category === ExpenseCategory::Fuel->value;

        $expense = new Expense([
            ...collect($data)->only(['spent_on', 'paid_by', 'paid_from_account_id', 'vehicle_id', 'duty_id', 'driver_id', 'description'])->all(),
            'category' => $category,
            'amount_minor' => $amount,
            'litres' => $fuel ? ($data['litres'] ?? null) : null,
            'full_tank' => $fuel && (bool) ($data['full_tank'] ?? false),
            'billable' => (bool) ($data['billable'] ?? ExpenseCategory::tryFrom($category)?->billableByDefault() ?? false),
        ]);
        $expense->forceFill([
            'submitted_by' => $by->id,
            'status' => $approve ? ExpenseStatus::Approved : ExpenseStatus::Submitted,
            'decided_by' => $approve ? $by->id : null,
            'decided_at' => $approve ? now() : null,
        ]);
        if ($fuel && isset($data['vehicle_id']) && $data['spent_on'] === app(CurrentOrganization::class)->today()->toDateString()) {
            // Entered at the pump: keep where the vehicle was and its GPS km, for km per litre and fill checks.
            $fix = VehiclePosition::where('vehicle_id', $data['vehicle_id'])->where('fixed_at', '>=', now()->subMinutes(30))->latest('fixed_at')->first();
            if ($fix) {
                $expense->forceFill(['latitude' => $fix->latitude, 'longitude' => $fix->longitude, 'gps_km' => $fix->device_km]);
            }
        }
        // One bill can be several photos or PDFs: the first in receipt_path, the rest in more_receipts.
        $directory = 'orgs/'.app(CurrentOrganization::class)->require().'/receipts';
        $stored = array_map(fn (UploadedFile $file) => $file->getMimeType() === 'application/pdf'
            ? ['path' => $file->storeAs($directory, Str::uuid().'.pdf', 'local'), 'mime' => 'application/pdf']
            : ['path' => Images::storeJpeg($file, $directory, 2000)[0], 'mime' => 'image/jpeg'], array_values(Arr::wrap($receipts)));
        if ($stored !== []) {
            $expense->forceFill(['receipt_path' => $stored[0]['path'], 'receipt_mime' => $stored[0]['mime'], 'more_receipts' => array_slice($stored, 1) ?: null]);
        }

        try {
            DB::transaction(function () use ($expense, $approve, $by) {
                $expense->save();
                if ($approve) {
                    self::post($expense, $by);
                }
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete(array_column($stored, 'path'));   // no orphan files
            throw $e;
        }
        if (! $approve) {
            Push::office('expenses.approve', 'Bill to approve: '.Money::format($expense->amount_minor),
                $expense->categoryName()." from {$by->name}".($expense->description ? " · {$expense->description}" : ''), route('expenses.show', $expense), $by);
        }

        return $expense;
    }

    /** $paidFrom: the money account an office-paid expense came out of, if not chosen when it was recorded. */
    public static function approve(Expense $expense, User $by, ?int $paidFrom = null): void
    {
        if ($paidFrom) {
            $expense->paid_from_account_id = $paidFrom;
        }
        self::decide($expense, ExpenseStatus::Approved, null, $by);
    }

    public static function reject(Expense $expense, string $reason, User $by): void
    {
        self::decide($expense, ExpenseStatus::Rejected, $reason, $by);
    }

    /**
     * The office corrects an expense: amount, what for, who paid, the date, the note. An approved one is
     * re-booked: its entry is reversed and the corrected one posted, so the driver's account and the trip's
     * profit follow. One already on an invoice is changed by cancelling that invoice first.
     *
     * @param  array<string, mixed>  $data  validated: category, amount, paid_by, spent_on, optional litres, paid_from_account_id, billable, description
     */
    public static function change(Expense $expense, array $data, User $by): void
    {
        $amount = Money::toMinor($data['amount']) ?: throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 1250 or 1250.50.']);
        $category = $data['category'];

        DB::transaction(function () use ($expense, $data, $amount, $category, $by) {
            $locked = Expense::lockForUpdate()->findOrFail($expense->id);
            if ($locked->invoice_id) {
                throw ValidationException::withMessages(['expense' => 'This charge is on an invoice. Cancel that invoice first, then change it.']);
            }
            if ($locked->status === ExpenseStatus::Rejected) {
                throw ValidationException::withMessages(['expense' => 'A rejected expense cannot be changed. Add a new one instead.']);
            }
            $expense->fill([
                'category' => $category, 'amount_minor' => $amount, 'spent_on' => $data['spent_on'], 'paid_by' => $data['paid_by'],
                'paid_from_account_id' => $data['paid_by'] === 'office' ? ($data['paid_from_account_id'] ?? $expense->paid_from_account_id) : null,
                'litres' => $category === ExpenseCategory::Fuel->value ? ($data['litres'] ?? null) : null,
                'billable' => (bool) ($data['billable'] ?? false), 'description' => $data['description'] ?? null,
            ]);
            if (! $expense->isDirty()) {
                return;
            }
            $expense->save();
            if ($locked->status === ExpenseStatus::Approved) {
                $today = app(CurrentOrganization::class)->today()->toDateString();
                if ($entry = self::entry($expense)) {
                    Ledger::reverse($entry, $today, 'Expense corrected: '.$expense->categoryName(), $by);
                }
                self::post($expense, $by);
            }
        });
    }

    /** The expense's live (not reversed) ledger entry, if it has been booked. */
    public static function entry(Expense $expense): ?JournalEntry
    {
        return JournalEntry::where('source_type', $expense->getMorphClass())->where('source_id', $expense->id)->whereNull('reversal_of_id')
            ->whereNotIn('id', JournalEntry::whereNotNull('reversal_of_id')->select('reversal_of_id'))->latest('id')->first();
    }

    /** Row-locked so two approvers clicking at once cannot both decide. */
    private static function decide(Expense $expense, ExpenseStatus $status, ?string $reason, User $by): void
    {
        DB::transaction(function () use ($expense, $status, $reason, $by) {
            $locked = Expense::lockForUpdate()->findOrFail($expense->id);
            if ($locked->status !== ExpenseStatus::Submitted) {
                throw ValidationException::withMessages(['expense' => "This expense is already {$locked->status->label()}."]);
            }
            $expense->forceFill(['status' => $status, 'reject_reason' => $reason, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            if ($status === ExpenseStatus::Approved) {
                self::post($expense, $by);
            }
        });
    }

    /** The line in the books the expense's category posts to. */
    private static function account(Expense $expense): Account
    {
        return (MoneyCategory::byKey('expense', $expense->category)
            ?? throw ValidationException::withMessages(['category' => 'This expense\'s category no longer exists. Choose another.']))->account;
    }

    /**
     * Book an approved expense: debit the expense account (with vehicle / duty / booking / driver for
     * profit reports); credit the money account it was paid from, or the driver's account when the
     * driver paid (the office then owes the driver until settlement).
     */
    private static function post(Expense $expense, User $by): void
    {
        if ($expense->paid_by === 'driver' && ! $expense->driver_id) {
            throw ValidationException::withMessages(['driver_id' => 'Choose the driver who paid, so it is repaid in their settlement.']);
        }
        $paidFrom = $expense->paid_by === 'office' && $expense->paid_from_account_id
            ? Account::money()->find($expense->paid_from_account_id) : null;
        if ($expense->paid_by === 'office' && ! $paidFrom) {
            throw ValidationException::withMessages(['paid_from_account_id' => 'Choose the money account this was paid from.']);
        }

        $dimensions = ['vehicle_id' => $expense->vehicle_id, 'duty_id' => $expense->duty_id, 'driver_id' => $expense->driver_id,
            'booking_id' => $expense->duty_id ? Duty::whereKey($expense->duty_id)->value('booking_id') : null];
        $memo = $expense->description;

        // The first booking keeps the plain key; a correction posts under the next number.
        $booked = JournalEntry::where('source_type', $expense->getMorphClass())->where('source_id', $expense->id)->whereNull('reversal_of_id')->count();
        Ledger::post("expense:{$expense->id}".($booked ? ':'.($booked + 1) : ''), $expense->spent_on->toDateString(), $expense->categoryName().($memo ? ": {$memo}" : ''), [
            ['account' => self::account($expense), 'debit' => $expense->amount_minor, 'memo' => $memo, ...$dimensions],
            ['account' => $paidFrom ?? 'drivers', 'credit' => $expense->amount_minor, 'memo' => $memo, ...$dimensions],
        ], $expense, $by);
    }
}
