<?php

namespace App\Domain\Ledger\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\JournalEntryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A posted journal entry. Immutable: corrections are reversals (Ledger::reverse).
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon $entry_date
 */
#[UseFactory(JournalEntryFactory::class)]
class JournalEntry extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<JournalEntryFactory> */
    use HasFactory;

    public const UPDATED_AT = null;

    protected $fillable = ['number', 'entry_date', 'narration', 'source_type', 'source_id', 'idempotency_key', 'reversal_of_id', 'posted_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['entry_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Journal entries are immutable; post a reversal instead.'));
        static::deleting(fn () => throw new LogicException('Journal entries are immutable; post a reversal instead.'));
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /** @return HasOne<JournalEntry, $this> */
    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }
}
