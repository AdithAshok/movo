<?php

namespace App\Domain\Bookings\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\RateCardFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A tariff: base fare including some km, a rate per extra km, and daily / nightly extras.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 */
#[UseFactory(RateCardFactory::class)]
class RateCard extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<RateCardFactory> */
    use HasFactory;

    public const BASES = ['trip' => 'Per trip (package)', 'day' => 'Per day'];

    protected $fillable = ['name', 'vehicle_category', 'basis', 'base_minor', 'included_km', 'extra_km_minor', 'driver_bata_minor', 'night_halt_minor', 'notes', 'is_active'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
