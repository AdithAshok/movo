<?php

namespace App\Domain\Documents\Models;

use App\Domain\Audit\Audited;
use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\DocumentVersionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One uploaded copy. Versions are never edited; a new upload adds a new version.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property Carbon|null $expires_on
 * @property Carbon $created_at
 */
#[UseFactory(DocumentVersionFactory::class)]
class DocumentVersion extends Model
{
    use Audited, BelongsToOrganization;

    /** @use HasFactory<DocumentVersionFactory> */
    use HasFactory;

    protected $fillable = ['document_id', 'path', 'original_name', 'mime', 'size', 'sha256', 'number', 'issued_on', 'expires_on', 'uploaded_by'];

    /** @var list<string> the storage path is internal */
    public array $auditExclude = ['path'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date'];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
