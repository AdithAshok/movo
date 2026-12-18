<?php

namespace App\Domain\Telemetry\Models;

use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\GpsDayFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A vehicle's GPS totals for one day, saved before that day's positions are deleted. Not audited: written by a job.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $vehicle_id
 * @property Carbon $date
 * @property array<string, int|float> $totals
 */
#[UseFactory(GpsDayFactory::class)]
class GpsDay extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<GpsDayFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['vehicle_id', 'date', 'totals'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['date' => 'date', 'totals' => 'array'];
    }
}
