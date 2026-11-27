<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ExportJobFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property list<array{id: string, version: int}> $selection
 * @property CarbonImmutable|null $expires_at
 * @property list<array{question_id: string|null, name: string|null, field: string, message: string}>|null $warnings
 * @property list<array{question_id: string|null, name: string|null, field: string, message: string}>|null $errors
 */
#[Fillable([
    'requested_by', 'format', 'mode', 'selection', 'disk', 'file_path', 'file_size',
    'status', 'question_count', 'warnings', 'errors', 'exporter_version', 'expires_at',
])]
#[Hidden(['disk', 'file_path', 'selection'])]
class ExportJob extends Model
{
    /** @use HasFactory<ExportJobFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['selection' => 'array', 'warnings' => 'array', 'errors' => 'array', 'expires_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
