<?php

namespace App\Domain\Telemetry\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\PlaceFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A place the business names (garage, airport, a regular customer), so GPS stops show its name.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property string $name
 * @property float $latitude
 * @property float $longitude
 * @property int $radius_m
 * @property bool $is_base
 */
#[UseFactory(PlaceFactory::class)]
class Place extends Model
{
    use Audited;
    use BelongsToOrganization;

    /** @use HasFactory<PlaceFactory> */
    use HasFactory;

    protected $fillable = ['name', 'latitude', 'longitude', 'radius_m', 'is_base', 'alert_on_visit'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'radius_m' => 'integer', 'is_base' => 'boolean', 'alert_on_visit' => 'boolean'];
    }
}
