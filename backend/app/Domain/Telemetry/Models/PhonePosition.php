<?php

namespace App\Domain\Telemetry\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One fix from the driver's phone during a duty. Not audited: written by the phone, never edited.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $duty_id
 * @property int $vehicle_id
 * @property Carbon $fixed_at
 * @property float $latitude
 * @property float $longitude
 * @property int $accuracy_m
 * @property int|null $speed_kmh
 * @property int|null $heading
 */
class PhonePosition extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $fillable = ['duty_id', 'vehicle_id', 'fixed_at', 'latitude', 'longitude', 'accuracy_m', 'speed_kmh', 'heading'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fixed_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'accuracy_m' => 'integer',
            'speed_kmh' => 'integer', 'heading' => 'integer'];
    }
}
