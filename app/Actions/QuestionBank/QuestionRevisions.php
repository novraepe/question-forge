<?php

namespace App\Actions\QuestionBank;

use App\Models\Question;
use App\Models\QuestionTag;
use App\Models\User;

class QuestionRevisions
{
    private const array Fields = [
        'name', 'question_type', 'subject_id', 'category_id', 'content_json', 'question_text',
        'config_json', 'general_feedback', 'general_feedback_json', 'default_mark', 'penalty', 'difficulty', 'bloom_level',
    ];

    private const array AnswerFields = ['answer_text', 'answer_json', 'fraction', 'feedback', 'feedback_json', 'sort_order'];

    /** @return array{question: array<string, mixed>, answers: list<array<string, mixed>>, tag_ids: list<string>} */
    public function snapshot(Question $question): array
    {
        return [
            'question' => $question->only(self::Fields),
            'answers' => array_values($question->answers()->get(self::AnswerFields)->map->only(self::AnswerFields)->all()),
            'tag_ids' => array_values($question->tags()->orderBy('question_tags.id')->get(['question_tags.id'])
                ->map(fn (QuestionTag $tag): string => $tag->id)->all()),
        ];
    }

    public function ensureCurrent(Question $question): void
    {
        if (! $question->revisions()->where('version', $question->version)->exists()) {
            $this->record($question, null, 'Versi awal');
        }
    }

    public function record(Question $question, ?User $actor, string $summary, ?string $previousStatus = null, ?string $comment = null): void
    {
        $question->revisions()->create([
            'version' => $question->version,
            'snapshot' => $this->snapshot($question),
            'changed_by' => $actor?->id,
            'change_summary' => $summary,
            'previous_status' => $previousStatus !== $question->status ? $previousStatus : null,
            'status' => $question->status,
            'comment' => $comment,
        ]);
    }
}
