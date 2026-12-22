<?php

namespace App\Domain\Parties\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A hotel or restaurant the business has a contact or a tie-up with. Shown on trip plans and bookings
 * when it is on or near the route, so the office and drivers call people they already know.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property string $type
 * @property float|null $latitude
 * @property float|null $longitude
 * @property bool $has_tie_up
 * @property Carbon|null $archived_at
 */
#[UseFactory(PartnerFactory::class)]
class Partner extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    public const TYPES = ['hotel' => 'Hotel', 'restaurant' => 'Restaurant'];

    protected $fillable = ['type', 'name', 'place', 'address', 'latitude', 'longitude', 'contact_person', 'phone', 'tie_up', 'has_tie_up'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'has_tie_up' => 'boolean', 'archived_at' => 'datetime'];
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? ucfirst($this->type);
    }

    public function icon(): string
    {
        return $this->type === 'hotel' ? 'bed-double' : 'utensils';
    }
}
