<?php

namespace App\Domain\Billing\Models;

use App\Domain\Audit\Audited;
use App\Domain\Bookings\Models\Booking;
use App\Domain\Identity\Models\User;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Support\Money;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An issued invoice. Its lines and total are fixed once issued; a mistake is fixed by cancelling
 * (the ledger entry is reversed) and issuing a new one.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $invoice_date
 * @property Carbon|null $due_date
 * @property int $total_minor
 */
#[UseFactory(InvoiceFactory::class)]
class Invoice extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<InvoiceFactory> */
    use HasFactory;

    protected $fillable = ['number', 'party_id', 'booking_id', 'invoice_date', 'due_date', 'total_minor', 'notes', 'issued_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'total_minor' => 'integer'];
    }

    public function auditName(): string
    {
        return $this->number.' '.Money::format($this->total_minor);
    }

    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('position');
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

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
