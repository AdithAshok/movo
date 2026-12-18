<?php

namespace App\Domain\Telemetry\Models;

use App\Domain\Audit\Audited;
use App\Domain\Identity\Models\User;
use App\Domain\Operations\Models\Duty;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\TripShareFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A live-location link for one duty, for passengers. The raw token is only ever in the link.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $duty_id
 * @property bool $show_driver_phone
 * @property Carbon $expires_at
 * @property Carbon|null $revoked_at
 * @property int $view_count
 * @property Carbon|null $last_viewed_at
 */
#[UseFactory(TripShareFactory::class)]
class TripShare extends Model
{
    use Audited;
    use BelongsToOrganization;

    /** @use HasFactory<TripShareFactory> */
    use HasFactory;

    protected $fillable = ['duty_id', 'token_hash', 'show_driver_phone', 'expires_at', 'revoked_at', 'created_by'];

    protected $hidden = ['token_hash'];

    /** @var list<string> */
    public array $auditExclude = ['view_count', 'last_viewed_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['show_driver_phone' => 'boolean', 'expires_at' => 'datetime', 'revoked_at' => 'datetime',
            'view_count' => 'integer', 'last_viewed_at' => 'datetime'];
    }

    public function auditName(): string
    {
        return 'Live location link';
    }

    /** @return BelongsTo<Duty, $this> */
    public function duty(): BelongsTo
    {
        return $this->belongsTo(Duty::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
