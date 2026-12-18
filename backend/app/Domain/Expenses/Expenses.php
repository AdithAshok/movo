<?php

namespace App\Domain\Expenses;

use App\Domain\Expenses\Enums\ExpenseCategory;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Models\Expense;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Ledger;
use App\Domain\Ledger\Models\Account;
use App\Domain\Operations\Models\Duty;
use App\Domain\Telemetry\Models\VehiclePosition;
use App\Domain\Tenancy\CurrentOrganization;
use App\Support\Images;
use App\Support\Money;
use Closure;
use Illuminate\Http\UploadedFile;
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
     * Validation rules shared by the office form and the driver's phone form.
     *
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'amount' => ['required', 'string', 'max:20'],
            'litres' => ['nullable', 'numeric', 'between:0.1,999'],
            'full_tank' => ['boolean'],
            'paid_by' => ['required', Rule::in(array_keys(Expense::PAID_BY))],
            'paid_from_account_id' => ['nullable', Rule::exists('accounts', 'id')->where('organization_id', app(CurrentOrganization::class)->require())->whereNotNull('money_kind')],
            'description' => ['nullable', 'string', 'max:255'],
            'receipt' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240', function (string $attribute, mixed $file, Closure $fail) {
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
            'receipt.mimes' => 'Attach a photo or a PDF of the bill.',
            'receipt.max' => 'The bill must be under 10 MB.',
        ];
    }

    /**
     * $data holds validated input plus spent_on and vehicle_id / duty_id / driver_id. An approver
     * recording it themselves approves it in the same step: there is nobody else to wait for.
     *
     * @param  array<string, mixed>  $data
     */
    public static function record(array $data, ?UploadedFile $receipt, User $by, bool $approve = false): Expense
    {
        $amount = Money::toMinor($data['amount']);
        if (! $amount) {
            throw ValidationException::withMessages(['amount' => 'Enter an amount in rupees, for example 1250 or 1250.50.']);
        }
        $category = ExpenseCategory::from($data['category']);

        $expense = new Expense([
            ...collect($data)->only(['spent_on', 'paid_by', 'paid_from_account_id', 'vehicle_id', 'duty_id', 'driver_id', 'description'])->all(),
            'category' => $category,
            'amount_minor' => $amount,
            'litres' => $category === ExpenseCategory::Fuel ? ($data['litres'] ?? null) : null,
            'full_tank' => $category === ExpenseCategory::Fuel && (bool) ($data['full_tank'] ?? false),
            'billable' => (bool) ($data['billable'] ?? $category->billableByDefault()),
        ]);
        $expense->forceFill([
            'submitted_by' => $by->id,
            'status' => $approve ? ExpenseStatus::Approved : ExpenseStatus::Submitted,
            'decided_by' => $approve ? $by->id : null,
            'decided_at' => $approve ? now() : null,
        ]);
        if ($category === ExpenseCategory::Fuel && isset($data['vehicle_id']) && $data['spent_on'] === app(CurrentOrganization::class)->today()->toDateString()) {
            // Entered at the pump: keep where the vehicle was and its GPS km, for km per litre and fill checks.
            $fix = VehiclePosition::where('vehicle_id', $data['vehicle_id'])->where('fixed_at', '>=', now()->subMinutes(30))->latest('fixed_at')->first();
            if ($fix) {
                $expense->forceFill(['latitude' => $fix->latitude, 'longitude' => $fix->longitude, 'gps_km' => $fix->device_km]);
            }
        }
        if ($receipt) {
            $directory = 'orgs/'.app(CurrentOrganization::class)->require().'/receipts';
            $expense->forceFill($receipt->getMimeType() === 'application/pdf'
                ? ['receipt_path' => $receipt->storeAs($directory, Str::uuid().'.pdf', 'local'), 'receipt_mime' => 'application/pdf']
                : ['receipt_path' => Images::storeJpeg($receipt, $directory, 2000)[0], 'receipt_mime' => 'image/jpeg']);
        }

        try {
            DB::transaction(function () use ($expense, $approve, $by) {
                $expense->save();
                if ($approve) {
                    self::post($expense, $by);
                }
            });
        } catch (Throwable $e) {
            if ($expense->receipt_path) {
                Storage::disk('local')->delete($expense->receipt_path);   // no orphan files
            }
            throw $e;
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

        Ledger::post("expense:{$expense->id}", $expense->spent_on->toDateString(), $expense->category->label().($memo ? ": {$memo}" : ''), [
            ['account' => config("ledger.expense_accounts.{$expense->category->value}"), 'debit' => $expense->amount_minor, 'memo' => $memo, ...$dimensions],
            ['account' => $paidFrom ?? 'drivers', 'credit' => $expense->amount_minor, 'memo' => $memo, ...$dimensions],
        ], $expense, $by);
    }
}
