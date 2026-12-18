<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Audit\Audited;
use App\Domain\Bookings\Enums\BookingStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\Duty;
use App\Domain\Parties\Models\Party;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\BookingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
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
 * @property string|null $schedule_change postponed | preponed | rescheduled
 * @property Carbon|null $previous_pickup_at
 * @property Carbon|null $reviewed_at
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
        return ['status' => BookingStatus::class, 'pickup_at' => 'datetime', 'return_at' => 'datetime',
            'previous_pickup_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    /**
     * Other trips still on (enquiries included) whose dates overlap this one's.
     *
     * @return Collection<int, self>
     */
    public function overlapping(): Collection
    {
        return self::with('customer')->whereKeyNot($this->id)->whereIn('status', BookingStatus::liveValues())
            ->where('pickup_at', '<', $this->return_at)->where('return_at', '>', $this->pickup_at)
            ->orderBy('pickup_at')->get();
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

    /** @return HasMany<BookingFollowUp, $this> */
    public function followUps(): HasMany
    {
        return $this->hasMany(BookingFollowUp::class)->orderByRaw('done_at IS NOT NULL')->orderBy('due_at');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** @return BelongsTo<Quotation, $this> */
    public function acceptedQuotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class, 'accepted_quotation_id');
    }
}
