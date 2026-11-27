<?php

namespace App\Models;

use Database\Factories\QuestionMediaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['uploaded_by', 'disk', 'path', 'original_name', 'mime_type', 'size_bytes', 'checksum'])]
class QuestionMedia extends Model
{
    /** @use HasFactory<QuestionMediaFactory> */
    use HasFactory, HasUlids;

    protected $table = 'question_media';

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

    public function availableFor(?Question $question, User $user): bool
    {
        if ($this->question_id !== null) {
            return $this->question_id === $question?->id;
        }

        return $this->uploaded_by === $user->id && $this->created_at?->isAfter(now()->subDay()) === true;
    }
}
