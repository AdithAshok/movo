<?php

namespace App\Domain\Ai\Models;

use App\Domain\Identity\Models\User;
use App\Domain\Tenancy\BelongsToOrganization;
use Database\Factories\AiRequestFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One question to MOVO AI and what came back. A log, not audited: it is the audit.
 *
 * @property int $organization_id added by the $table->tenant() migration helper, which Larastan cannot read
 * @property int|null $user_id
 * @property string $question
 * @property string|null $answer
 * @property string $status answered | refused | failed
 * @property list<array{name: string, input: array<string, mixed>, output: array<string, mixed>}>|null $tool_calls
 * @property list<string>|null $unverified
 * @property string $model
 * @property int $input_tokens
 * @property int $output_tokens
 * @property Carbon $created_at
 */
#[UseFactory(AiRequestFactory::class)]
class AiRequest extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<AiRequestFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'question', 'answer', 'status', 'tool_calls', 'unverified', 'model', 'input_tokens', 'output_tokens'];

    protected function casts(): array
    {
        return ['tool_calls' => 'array', 'unverified' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function verified(): bool
    {
        return $this->status === 'answered' && ($this->unverified ?? []) === [];
    }
}
