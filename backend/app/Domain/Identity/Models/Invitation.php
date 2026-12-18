<?php

namespace App\Domain\Identity\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tenancy\Models\Branch;
use Database\Factories\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 */
#[UseFactory(InvitationFactory::class)]
class Invitation extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<InvitationFactory> */
    use HasFactory;

    public const VALID_DAYS = 7;

    protected $fillable = ['name', 'email', 'phone', 'role_id', 'branch_id', 'driver_id', 'token_hash', 'invited_by', 'expires_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime'];
    }

    /**
     * The link token is the credential, so lookup by token deliberately ignores the organisation
     * scope: the person opening the link is not signed in to any organisation yet.
     */
    public static function findPendingByToken(string $token): ?self
    {
        return static::withoutGlobalScope('organization')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('accepted_at')
            ->where('expires_at', '>', now())
            ->first();
    }

    /** @param Builder<self> $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at');
    }

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
