<?php

namespace App\Domain\Operations\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\OdometerReadingFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $read_at
 */
#[UseFactory(OdometerReadingFactory::class)]
class OdometerReading extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<OdometerReadingFactory> */
    use HasFactory;

    protected $fillable = ['vehicle_id', 'duty_id', 'reading_km', 'read_at', 'source', 'photo_path', 'recorded_by'];

    /** @var list<string> the storage path is internal */
    public array $auditExclude = ['photo_path'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /** The highest reading recorded for the vehicle so far (odometers only go up). */
    public static function latestFor(int $vehicleId): ?self
    {
        return static::where('vehicle_id', $vehicleId)->orderByDesc('reading_km')->first();
    }
}
