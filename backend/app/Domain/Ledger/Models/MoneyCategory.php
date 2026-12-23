<?php

namespace App\Domain\Ledger\Models;

use App\Domain\Audit\Audited;
use App\Domain\Expenses\Enums\ExpenseCategory;
use App\Domain\Ledger\Ledger;
use App\Domain\Tenancy\BelongsToOrganization;
use App\Domain\Tenancy\CurrentOrganization;
use Database\Factories\MoneyCategoryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * An income or expense category (diesel, toll, commission, AdBlue...). Expenses and income record its key; it
 * posts to its account, so the books and the category report follow it. Each business starts from the
 * built-in expense kinds (ExpenseCategory, on their old accounts) and INCOME_DEFAULTS, and adds its own.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property string $type
 * @property string $key
 * @property string $name
 * @property int $account_id
 * @property Carbon|null $archived_at
 */
#[UseFactory(MoneyCategoryFactory::class)]
class MoneyCategory extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<MoneyCategoryFactory> */
    use HasFactory;

    public const TYPES = ['expense' => 'Expense', 'income' => 'Income'];

    /** key => [name, system account or null for a new account of its own] */
    public const INCOME_DEFAULTS = [
        'trip' => ['Trip income', 'trip_income'],              // invoices post here too
        'commission' => ['Commission (hotels, partners)', null],
        'hire' => ['Vehicle hire to other operators', null],
        'other' => ['Other income', null],
    ];

    /** @var array<int, array<string, string>> per organisation: "type:key" => name, for labels on lists */
    private static array $names = [];

    protected $fillable = ['type', 'key', 'name', 'account_id'];

    protected static function booted(): void
    {
        static::saved(fn () => self::$names = []);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['archived_at' => 'datetime'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /**
     * The current organisation's categories (of one type), hidden ones included; the defaults are added the first time.
     *
     * @return Collection<int, static>
     */
    public static function listed(?string $type = null): Collection
    {
        if (! static::query()->exists()) {
            self::addDefaults();
        }

        return static::query()->with('account')->when($type, fn ($q) => $q->where('type', $type))->orderBy('type')->orderBy('name')->get();
    }

    /** @return array<string, string> key => name, for a form's choices (hidden ones left out, except $keep) */
    public static function options(string $type, ?string $keep = null): array
    {
        return self::listed($type)->filter(fn (self $c) => ! $c->archived_at || $c->key === $keep)->pluck('name', 'key')->all();
    }

    public static function label(string $type, string $key): string
    {
        $organization = app(CurrentOrganization::class)->require();
        self::$names[$organization] ??= self::listed()->mapWithKeys(fn (self $c) => ["{$c->type}:{$c->key}" => $c->name])->all();

        return self::$names[$organization]["{$type}:{$key}"] ?? ExpenseCategory::tryFrom($key)?->label() ?? ucfirst(str_replace('-', ' ', $key));
    }

    public static function byKey(string $type, string $key): ?self
    {
        return self::listed($type)->firstWhere('key', $key);
    }

    private static function addDefaults(): void
    {
        $rows = [];
        foreach (ExpenseCategory::cases() as $category) {
            $rows[] = ['expense', $category->value, $category->label(), Ledger::account(config("ledger.expense_accounts.{$category->value}"))];
        }
        foreach (self::INCOME_DEFAULTS as $key => [$name, $system]) {
            $rows[] = ['income', $key, $name, $system ? Ledger::account($system) : (Account::where('type', 'income')->where('name', $name)->first() ?? Ledger::addAccount($name, 'income'))];
        }
        try {
            foreach ($rows as [$type, $key, $name, $account]) {
                static::create(['type' => $type, 'key' => $key, 'name' => $name, 'account_id' => $account->id]);
            }
        } catch (UniqueConstraintViolationException) {
            // another request added them a moment earlier
        }
    }
}
