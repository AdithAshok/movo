<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Audit\Audited;
use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property BookingStatus $status
 * @property Carbon $pickup_at
 * @property Carbon $return_at
 */
#[UseFactory(BookingFactory::class)]
class Booking extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<BookingFactory> */
    use HasFactory;

    protected $fillable = ['number', 'party_id', 'status', 'pickup_at', 'return_at', 'pickup_location', 'drop_location', 'passengers', 'vehicle_category', 'notes', 'created_by'];

    /** @return array<string, string|class-string> */
    protected function casts(): array
    {
        return ['status' => BookingStatus::class, 'pickup_at' => 'datetime', 'return_at' => 'datetime'];
    }

    public function auditName(): string
    {
        return $this->number;
    }

    /** Calendar days the trip spans in the organisation's timezone, counting both ends. */
    public function days(string $timezone): int
    {
        return (int) $this->pickup_at->copy()->timezone($timezone)->startOfDay()
            ->diffInDays($this->return_at->copy()->timezone($timezone)->startOfDay()) + 1;
    }

    /** "Kochi → Munnar → Thekkady" from pickup, stops and drop. */
    public function route(): string
    {
        return collect([$this->pickup_location, ...$this->stops->pluck('place'), $this->drop_location])
            ->filter()->implode(' → ');
    }

    /** @return BelongsTo<Party, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Party::class, 'party_id');
    }

    /** @return HasMany<BookingStop, $this> */
    public function stops(): HasMany
    {
        return $this->hasMany(BookingStop::class)->orderBy('position');
    }

    /** @return HasMany<Quotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class)->orderByDesc('version');
    }

    /** @return HasMany<Duty, $this> */
    public function duties(): HasMany
    {
        return $this->hasMany(Duty::class)->orderBy('planned_start_at');
    }

    /** @return BelongsTo<Quotation, $this> */
    public function acceptedQuotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'accepted_quotation_id');
    }
}
