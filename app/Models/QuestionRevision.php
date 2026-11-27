<?php

namespace App\Models;

use Database\Factories\QuestionRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['version', 'snapshot', 'changed_by', 'change_summary', 'previous_status', 'status', 'comment'])]
class QuestionRevision extends Model
{
    /** @use HasFactory<QuestionRevisionFactory> */
    use HasFactory, HasUlids;

    public const UPDATED_AT = null;

    /** @return array{snapshot: 'array'} */
    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }

    /** @return BelongsTo<Question, $this> */
    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
