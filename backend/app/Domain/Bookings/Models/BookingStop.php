<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 */
class BookingStop extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['booking_id', 'position', 'place', 'day', 'night_halt'];
}
