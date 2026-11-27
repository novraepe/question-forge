<?php

namespace App\Models;

use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @property QuestionType $question_type */
#[Fillable([
    'subject_id', 'category_id', 'created_by', 'name', 'question_type', 'question_text',
    'content_json', 'config_json', 'general_feedback', 'general_feedback_json',
    'default_mark', 'penalty', 'difficulty', 'bloom_level', 'status', 'version',
])]
class Question extends Model
{
    /** @use HasFactory<QuestionFactory> */
    use HasFactory, HasUlids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'question_type' => QuestionType::class,
            'content_json' => 'array',
            'config_json' => 'array',
            'general_feedback_json' => 'array',
            'default_mark' => 'decimal:5',
            'penalty' => 'decimal:5',
            'version' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return HasMany<QuestionAnswer, $this> */
    public function answers(): HasMany
    {
        return $this->hasMany(QuestionAnswer::class)->orderBy('sort_order');
    }
}
