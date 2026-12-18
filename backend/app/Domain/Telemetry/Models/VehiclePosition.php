<?php

namespace App\Domain\Telemetry\Models;

use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\VehiclePositionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One fix from a vehicle's tracker. Not audited: written by the poller, never edited.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $vehicle_id
 * @property Carbon $fixed_at
 * @property float $latitude
 * @property float $longitude
 * @property int $speed_kmh
 * @property int|null $heading
 * @property bool|null $ignition
 * @property float|null $device_km
 * @property array<string, scalar>|null $extra
 */
#[UseFactory(VehiclePositionFactory::class)]
class VehiclePosition extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<VehiclePositionFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['vehicle_id', 'fixed_at', 'latitude', 'longitude', 'speed_kmh', 'heading', 'ignition', 'device_km', 'extra'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['fixed_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'speed_kmh' => 'integer',
            'heading' => 'integer', 'ignition' => 'boolean', 'device_km' => 'float', 'extra' => 'array'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }
}
