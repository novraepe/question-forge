<?php

namespace App\Actions\QuestionBank;

use App\Models\Question;
use Illuminate\Database\Eloquent\Builder;

class QuestionBankFilters
{
    public const array Sorts = [
        'updated_desc' => ['updated_at', 'desc'],
        'updated_asc' => ['updated_at', 'asc'],
        'created_desc' => ['created_at', 'desc'],
        'created_asc' => ['created_at', 'asc'],
        'name_asc' => ['name', 'asc'],
        'name_desc' => ['name', 'desc'],
    ];

    /** @param Builder<Question> $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Question>
     */
    public function apply(Builder $query, array $filters): Builder
    {
        foreach (['subject_id', 'category_id', 'status', 'question_type', 'difficulty', 'bloom_level', 'created_by'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (isset($filters['q'])) {
            $search = $filters['q'];
            $query->where(fn (Builder $fields) => $fields
                ->whereLike('name', '%'.$search.'%')->orWhereLike('question_text', '%'.$search.'%'));
        }

        $query->when($filters['tag_id'] ?? null, fn (Builder $query, string $tag) => $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey($tag)));
        $query->when($filters['from'] ?? null, fn (Builder $query, string $from) => $query->where('created_at', '>=', $from.' 00:00:00'));
        $query->when($filters['to'] ?? null, fn (Builder $query, string $to) => $query->where('created_at', '<=', $to.' 23:59:59'));

        [$sort, $direction] = self::Sorts[$filters['sort'] ?? 'updated_desc'];

        return $query->orderBy($sort, $direction)->orderBy('id');
    }
}
