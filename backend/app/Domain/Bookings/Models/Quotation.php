<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Audit\Audited;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\QuotationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A quote as sent to the customer. Never edited: a revision is a new version.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property list<array{label: string, detail: string, amount_minor: int}> $lines
 * @property Carbon|null $valid_until
 * @property Carbon $created_at
 */
#[UseFactory(QuotationFactory::class)]
class Quotation extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<QuotationFactory> */
    use HasFactory;

    protected $fillable = ['booking_id', 'version', 'basis', 'base_minor', 'included_km', 'extra_km_minor', 'estimated_km', 'days', 'nights',
        'driver_bata_minor', 'night_halt_minor', 'permit_minor', 'discount_minor', 'lines', 'total_minor', 'valid_until', 'terms', 'created_by'];

    /** @var list<string> the calculated lines repeat the inputs */
    public array $auditExclude = ['lines'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['lines' => 'array', 'valid_until' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Quotations are not edited; create a new version.'));
    }

    public function auditName(): string
    {
        return 'Quote v'.$this->version;
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
