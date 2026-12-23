<?php

namespace App\Domain\Parties\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A hotel, homestay, restaurant, workshop... (its category, PartnerCategory) the business has a contact or a tie-up with. Shown on trip plans and bookings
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

    protected $fillable = ['type', 'name', 'place', 'address', 'latitude', 'longitude', 'contact_person', 'phone', 'tie_up', 'has_tie_up'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'has_tie_up' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** @return BelongsTo<PartnerCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(PartnerCategory::class, 'type', 'key');   // the organisation scope keeps it to this business's list
    }

    public function typeLabel(): string
    {
        // Before the business's list exists (PartnerCategory::listed), the built-in name.
        return $this->category->name ?? PartnerCategory::DEFAULTS[$this->type][0] ?? ucfirst(str_replace('-', ' ', $this->type));
    }

    public function group(): string
    {
        return $this->category->group ?? PartnerCategory::DEFAULTS[$this->type][1] ?? 'stay';
    }

    public function icon(): string
    {
        return PartnerCategory::ICONS[$this->group()];
    }
}
