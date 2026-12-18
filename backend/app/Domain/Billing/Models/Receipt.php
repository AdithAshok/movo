<?php

namespace App\Domain\Billing\Models;

use App\Domain\Audit\Audited;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Identity\Models\User;
use App\Domain\Ledger\Models\Account;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Support\Money;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Money received from a customer: an advance before the trip or payment of an invoice. It goes into
 * a money account, or to a driver who collected it (the driver then owes it to the office).
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $received_on
 * @property int $amount_minor
 */
#[UseFactory(ReceiptFactory::class)]
class Receipt extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;

    public const METHODS = ['cash' => 'Cash', 'upi' => 'UPI', 'bank' => 'Bank transfer', 'card' => 'Card', 'cheque' => 'Cheque'];

    protected $fillable = ['number', 'party_id', 'booking_id', 'received_on', 'amount_minor', 'method', 'account_id', 'collected_by_driver_id', 'reference', 'notes', 'recorded_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['received_on' => 'date', 'amount_minor' => 'integer'];
    }

    public function auditName(): string
    {
        return $this->number.' '.Money::format($this->amount_minor);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** Where the money is: "SBI current" or "With Suresh (driver)". */
    public function heldBy(): string
    {
        return $this->account->name ?? ('With '.($this->collector->name ?? 'driver').' (driver)');
    }

    /** @return BelongsTo<Party, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function collector(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'collected_by_driver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
