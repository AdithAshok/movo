<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Call back on…" for an enquiry or booking.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $due_at
 * @property Carbon|null $done_at
 */
class BookingFollowUp extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['booking_id', 'due_at', 'note', 'created_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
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
