<?php

namespace App\Models;

use Database\Factories\AiJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property AiTask $task
 * @property array<string, mixed>|null $input_payload
 * @property array{candidates: array<int, array{draft: array<string, mixed>, warnings: list<string>, errors: array<string, string>}>, report?: array<string, mixed>, rationale?: string|null, warnings?: list<string>}|null $output_payload
 * @property list<array{row: int, offset: int, count: int, status: string, round: int, error?: string}>|null $generation_parts
 * @property array<int, string>|null $accepted
 */
#[Fillable([
    'user_id', 'question_id', 'source_version', 'idempotency_key', 'task', 'provider', 'model',
    'prompt_version', 'input_payload', 'output_payload', 'accepted', 'status', 'input_tokens',
    'output_tokens', 'latency_ms', 'error_code', 'error_message', 'finished_at', 'generation_parts',
])]
#[Hidden(['input_payload', 'output_payload', 'idempotency_key', 'generation_parts'])]
class AiJob extends Model
{
    /** @use HasFactory<AiJobFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'task' => AiTask::class,
            'input_payload' => 'encrypted:array',
            'output_payload' => 'encrypted:array',
            'accepted' => 'array',
            'generation_parts' => 'array',
            'source_version' => 'integer',
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'latency_ms' => 'integer',
            'finished_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}
