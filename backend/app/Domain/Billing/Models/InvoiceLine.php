<?php

namespace App\Domain\Billing\Models;

use App\Domain\Expenses\Models\Expense;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\InvoiceLineFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int $amount_minor
 */
#[UseFactory(InvoiceLineFactory::class)]
class InvoiceLine extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<InvoiceLineFactory> */
    use HasFactory;

    protected $fillable = ['invoice_id', 'position', 'kind', 'label', 'detail', 'amount_minor', 'expense_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount_minor' => 'integer'];
    }

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }
}
