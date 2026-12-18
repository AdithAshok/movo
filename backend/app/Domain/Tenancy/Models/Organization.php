<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Identity\Models\User;
use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property array{reminder_days?: list<int>, books_start_on?: string, books_closed_until?: string|null, logo_path?: string, gps_speed_limit_kmh?: int}|null $settings
 */
#[UseFactory(OrganizationFactory::class)]
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use HasFactory;

    protected $fillable = ['name', 'legal_name', 'gstin', 'gst_registered', 'state_code', 'address', 'phone', 'email', 'timezone', 'currency', 'fy_start_month', 'status', 'plan_code', 'settings'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['settings' => 'array', 'gst_registered' => 'boolean'];
    }

    /** @return BelongsToMany<User, $this> */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('status', 'branch_id', 'joined_at')->withTimestamps();
    }
}
