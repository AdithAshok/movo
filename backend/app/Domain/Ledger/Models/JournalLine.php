<?php

namespace App\Domain\Ledger\Models;

use App\Domain\Bookings\Models\Booking;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\People\Models\Driver;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\JournalLineFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $debit_minor
 * @property int $credit_minor
 */
#[UseFactory(JournalLineFactory::class)]
class JournalLine extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<JournalLineFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    public const DIMENSIONS = ['vehicle_id', 'duty_id', 'booking_id', 'party_id', 'driver_id'];

    protected $fillable = ['journal_entry_id', 'account_id', 'debit_minor', 'credit_minor', 'vehicle_id', 'duty_id', 'booking_id', 'party_id', 'driver_id', 'memo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['debit_minor' => 'integer', 'credit_minor' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Journal lines are immutable; post a reversal instead.'));
        static::deleting(fn () => throw new LogicException('Journal lines are immutable; post a reversal instead.'));
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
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

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<Party, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }
}
