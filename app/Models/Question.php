<?php

namespace App\Models;

use Database\Factories\QuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property QuestionType $question_type
 * @property array<string, mixed> $config_json
 */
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

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /** @return BelongsTo<QuestionCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(QuestionCategory::class, 'category_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsToMany<QuestionTag, $this> */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(QuestionTag::class, 'question_tag', 'question_id', 'tag_id');
    }

    /** @return BelongsToMany<User, $this> */
    public function sharedWith(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'question_shares');
    }

    /** @return HasMany<QuestionMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(QuestionMedia::class);
    }

    /** @return HasMany<QuestionRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(QuestionRevision::class);
    }

    /** @return HasMany<ReviewTask, $this> */
    public function reviewTasks(): HasMany
    {
        return $this->hasMany(ReviewTask::class);
    }

    /** @return HasMany<ReviewTask, $this> */
    public function activeReviews(): HasMany
    {
        return $this->reviewTasks()->where('status', QuestionStatus::InReview);
    }

    /** @param Builder<Question> $query */
    #[Scope]
    protected function visibleTo(Builder $query, User $user, OrganizationRole $role): void
    {
        match ($role) {
            OrganizationRole::Administrator => null,
            OrganizationRole::Teacher => $query->where(fn (Builder $questions) => $questions
                ->where('created_by', $user->id)->orWhereHas('sharedWith', fn (Builder $people) => $people->whereKey($user->id))),
            OrganizationRole::Reviewer => $query->where('status', QuestionStatus::InReview)
                ->whereHas('activeReviews', fn (Builder $reviews) => $reviews->where('assigned_to', $user->id)),
        };
    }
}
