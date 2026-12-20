<?php

namespace App\Domain\Telemetry\Models;

use App\Domain\Audit\Audited;
use App\Domain\Fleet\Models\Vehicle;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\GpsTrackerFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $vehicle_id
 * @property string $provider
 * @property string $credential
 * @property bool $is_active
 * @property Carbon|null $last_polled_at
 * @property string|null $last_error
 * @property Carbon|null $alerted_at
 * @property int|null $current_place_id the alerting place the vehicle is in now
 * @property Carbon|null $idle_alerted_at
 * @property Carbon|null $silent_alerted_at
 */
#[UseFactory(GpsTrackerFactory::class)]
class GpsTracker extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<GpsTrackerFactory> */
    use HasFactory;

    protected $fillable = ['vehicle_id', 'provider', 'credential', 'is_active'];

    /** @var list<string> the vendor login never shows in arrays or the change history */
    protected $hidden = ['credential'];

    /** @var list<string> bookkeeping of the poller, not a change anyone makes */
    public array $auditExclude = ['last_polled_at', 'last_error', 'alerted_at'];

    /** @var array<string, mixed> a new model does not read the column default back */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['credential' => 'encrypted', 'is_active' => 'boolean', 'last_polled_at' => 'datetime', 'alerted_at' => 'datetime',
            'idle_alerted_at' => 'datetime', 'silent_alerted_at' => 'datetime', 'current_place_id' => 'integer'];
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function providerLabel(): string
    {
        return (string) config("gps.providers.{$this->provider}.label", $this->provider);
    }
}
