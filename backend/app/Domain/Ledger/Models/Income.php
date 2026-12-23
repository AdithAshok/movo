<?php

namespace App\Domain\Ledger\Models;

use App\Domain\Audit\Audited;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Support\Money;
use Database\Factories\IncomeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money that came in other than through an invoice: commission from a hotel, a vehicle hired to another
 * operator, a cash trip with no invoice. Recorded by the office into a cash or bank account (Incomes).
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property string $category a MoneyCategory key of type income
 * @property int $amount_minor
 * @property Carbon $received_on
 * @property Carbon|null $voided_at
 */
#[UseFactory(IncomeFactory::class)]
class Income extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<IncomeFactory> */
    use HasFactory;

    protected $fillable = ['category', 'amount_minor', 'received_on', 'account_id', 'vehicle_id', 'duty_id', 'party_id', 'description'];

    /** @var list<string> the storage path is internal */
    public array $auditExclude = ['receipt_path'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount_minor' => 'integer', 'voided_at' => 'datetime'];
    }

    public function categoryName(): string
    {
        return MoneyCategory::label('income', $this->category);
    }

    public function auditName(): string
    {
        return $this->categoryName().' '.Money::format($this->amount_minor);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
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

    /** @return BelongsTo<Party, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
