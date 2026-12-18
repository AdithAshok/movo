<?php

namespace App\Domain\Ledger\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property string $type
 * @property string|null $money_kind
 * @property bool $is_active
 */
#[UseFactory(AccountFactory::class)]
class Account extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<AccountFactory> */
    use HasFactory;

    public const TYPES = ['asset' => 'Asset', 'liability' => 'Liability', 'equity' => 'Equity', 'income' => 'Income', 'expense' => 'Expense'];

    public const MONEY_KINDS = ['cash' => 'Cash', 'bank' => 'Bank account', 'wallet' => 'Wallet (FASTag, UPI)'];

    protected $fillable = ['code', 'name', 'type', 'system_key', 'money_kind', 'is_active'];

    /** @var array<string, mixed> a new model does not read the column default back */
    protected $attributes = ['is_active' => true];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function auditName(): string
    {
        return $this->name;
    }

    /** Assets and expenses grow with debits; the rest with credits. */
    public function isDebitNormal(): bool
    {
        return in_array($this->type, ['asset', 'expense'], true);
    }

    /** Signed balance in the account's normal direction. */
    public function balanceFrom(int $debits, int $credits): int
    {
        return $this->isDebitNormal() ? $debits - $credits : $credits - $debits;
    }

    /** @param  Builder<Account>  $query */
    public function scopeMoney(Builder $query): void
    {
        $query->whereNotNull('money_kind')->where('is_active', true)->orderBy('code');
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
