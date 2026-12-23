<?php

namespace App\Domain\Expenses\Models;

use App\Domain\Audit\Audited;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Ledger\Models\MoneyCategory;
use App\Domain\Operations\Models\Duty;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Support\Money;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A trip or vehicle cost: fuel, toll, parking, permit, repair... Drivers submit from their phone and
 * the office approves; approved expenses are posted to the ledger in R3.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $spent_on
 * @property string $category a MoneyCategory key: the built-in ones are ExpenseCategory's values
 * @property ExpenseStatus $status
 * @property int $amount_minor
 * @property Carbon|null $decided_at
 */
#[UseFactory(ExpenseFactory::class)]
class Expense extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    public const PAID_BY = ['driver' => 'Driver (to be settled)', 'office' => 'Office / company account'];

    protected $fillable = ['spent_on', 'category', 'amount_minor', 'litres', 'paid_by', 'paid_from_account_id', 'billable', 'vehicle_id', 'duty_id', 'driver_id', 'description', 'full_tank'];

    /** @var list<string> the storage path is internal */
    public array $auditExclude = ['receipt_path', 'receipt_mime', 'more_receipts'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return [
            'full_tank' => 'boolean', 'gps_km' => 'float', 'latitude' => 'float', 'longitude' => 'float',
            'spent_on' => 'date', 'status' => ExpenseStatus::class,
            'amount_minor' => 'integer', 'billable' => 'boolean', 'decided_at' => 'datetime', 'more_receipts' => 'array',
        ];
    }

    /**
     * Every file of the bill, the first one first.
     *
     * @return list<array{path: string, mime: string}>
     */
    public function receipts(): array
    {
        return $this->receipt_path ? [['path' => $this->receipt_path, 'mime' => (string) $this->receipt_mime], ...($this->more_receipts ?? [])] : [];
    }

    public function categoryName(): string
    {
        return MoneyCategory::label('expense', $this->category);
    }

    public function auditName(): string
    {
        return $this->categoryName().' '.Money::format($this->amount_minor);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Duty, $this> */
    public function duty(): BelongsTo
    {
        return $this->belongsTo(Duty::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function paidFrom(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'paid_from_account_id');
    }

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
