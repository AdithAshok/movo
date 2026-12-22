<?php

namespace App\Domain\Operations\Models;

use App\Domain\Audit\Audited;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\DutyInspectionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property array<string, string> $items
 */
#[UseFactory(DutyInspectionFactory::class)]
class DutyInspection extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<DutyInspectionFactory> */
    use HasFactory;

    protected $fillable = ['duty_id', 'stage', 'items', 'problems', 'notes', 'recorded_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['items' => 'array'];
    }

    /** @return list<string> labels of the items marked as a problem */
    public function problemLabels(): array
    {
        return array_map(fn ($key) => config("inspection.items.{$key}", $key),
            array_keys(array_filter($this->items, fn ($v) => $v === 'problem')));
    }

    /** @return BelongsTo<Duty, $this> */
    public function duty(): BelongsTo
    {
        return $this->belongsTo(Duty::class);
    }
}
