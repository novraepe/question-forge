<?php

namespace App\Models;

use Database\Factories\ReviewCommentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['body', 'user_id'])]
class ReviewComment extends Model
{
    /** @use HasFactory<ReviewCommentFactory> */
    use HasFactory, HasUlids;

    public const UPDATED_AT = null;

    /** @return BelongsTo<ReviewTask, $this> */
    public function reviewTask(): BelongsTo
    {
        return $this->belongsTo(ReviewTask::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
