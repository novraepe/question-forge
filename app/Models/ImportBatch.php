<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\ImportBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, array{path: string, mime: string, size: int, checksum: string, name: string}>|null $assets
 * @property list<string>|null $warnings
 * @property string|null $ai_destination
 * @property CarbonImmutable|null $purged_at
 */
#[Fillable([
    'uploaded_by', 'disk', 'file_path', 'original_filename', 'file_type', 'status', 'generation',
    'ai_allowed', 'ai_destination', 'parser_version', 'template_version', 'total_questions', 'parsed_questions',
    'failed_questions', 'assets', 'warnings', 'error_summary', 'purged_at',
])]
class ImportBatch extends Model
{
    /** @use HasFactory<ImportBatchFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['assets' => 'array', 'warnings' => 'array', 'ai_allowed' => 'boolean', 'generation' => 'integer', 'purged_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<ImportItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ImportItem::class);
    }
}
