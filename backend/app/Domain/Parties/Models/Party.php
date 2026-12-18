<?php

namespace App\Domain\Parties\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\PartyFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A customer, a supplier, or both.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon|null $archived_at
 */
#[UseFactory(PartyFactory::class)]
class Party extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<PartyFactory> */
    use HasFactory;

    public const KINDS = ['individual' => 'Individual', 'company' => 'Company'];

    protected $fillable = ['kind', 'name', 'contact_person', 'phone', 'email', 'gstin', 'state_code', 'address', 'is_customer', 'is_supplier', 'notes'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['is_customer' => 'boolean', 'is_supplier' => 'boolean', 'archived_at' => 'datetime'];
    }

    /** "Customer", "Supplier" or "Customer and supplier". */
    public function roleLabel(): string
    {
        return match (true) {
            $this->is_customer && $this->is_supplier => 'Customer and supplier',
            $this->is_supplier => 'Supplier',
            default => 'Customer',
        };
    }

    public function stateName(): ?string
    {
        return $this->state_code ? (config('india.states')[$this->state_code] ?? $this->state_code) : null;
    }
}
