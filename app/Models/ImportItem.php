<?php

namespace App\Models;

use Database\Factories\ImportItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property array<string, mixed> $raw_content
 * @property array<string, mixed> $parsed_payload
 * @property list<string> $warnings
 * @property array<string, string> $errors
 */
#[Fillable(['source_order', 'version', 'question_id', 'raw_content', 'parsed_payload', 'answer_key_status', 'status', 'warnings', 'errors'])]
class ImportItem extends Model
{
    /** @use HasFactory<ImportItemFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'raw_content' => 'array', 'parsed_payload' => 'array', 'warnings' => 'array', 'errors' => 'array', 'version' => 'integer',
        ];
    }

    /** @return BelongsTo<ImportBatch, $this> */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class);
    }
}
