<?php

namespace App\Domain\Documents\Models;

use App\Domain\Audit\Audited;
use App\Domain\Documents\Documents;
use App\Domain\Documents\ExpiryStatus;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tenancy\CurrentOrganization;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon|null $issued_on
 * @property Carbon|null $expires_on
 * @property Carbon|null $verified_at
 */
#[UseFactory(DocumentFactory::class)]
class Document extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = ['documentable_type', 'documentable_id', 'type', 'number', 'issued_on', 'expires_on', 'amount_minor', 'notes'];

    /** @var list<string> internal links; a new copy is recorded on the version itself */
    public array $auditExclude = ['documentable_type', 'documentable_id', 'current_version_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'verified_at' => 'datetime'];
    }

    /** @return array{label: string, expires: bool, required: bool, amount?: bool, from_driver?: bool, hint?: string} */
    public function definition(): array
    {
        return Documents::definition($this->documentable_type, $this->type);
    }

    public function label(): string
    {
        return $this->definition()['label'];
    }

    /** How the audit log names this record. */
    public function auditName(): string
    {
        return $this->label();
    }

    public function hasCopy(): bool
    {
        return $this->current_version_id !== null;
    }

    /**
     * Dates come first (an expired document is the most urgent), then a missing copy or date.
     * Must match the SQL in Documents::whereStatus().
     */
    public function status(): ExpiryStatus
    {
        if ($this->definition()['expires']) {
            $byDate = ExpiryStatus::for($this->expires_on, app(CurrentOrganization::class)->today());
            if ($byDate !== ExpiryStatus::Valid) {
                return $byDate;   // Missing (no date), Expired or Expiring
            }
        }

        return $this->hasCopy() ? ExpiryStatus::Valid : ExpiryStatus::Missing;
    }

    /** @return MorphTo<Model, $this> */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<DocumentVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(DocumentVersion::class)->latest('id');
    }

    /** @return BelongsTo<DocumentVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentVersion::class, 'current_version_id');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
