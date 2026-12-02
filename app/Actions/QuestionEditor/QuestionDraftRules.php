<?php

namespace App\Actions\QuestionEditor;

use App\Models\Organization;
use App\Models\QuestionType;
use Illuminate\Validation\Rule;

class QuestionDraftRules
{
    /** @return array<string, list<mixed>> */
    public function for(Organization $organization, mixed $questionType, bool $requireVersion = false): array
    {
        $type = is_string($questionType) ? QuestionType::tryFrom($questionType) : null;
        $multiple = $type?->isMultipleChoice() === true;
        $short = $type === QuestionType::ShortAnswer;
        $trueFalse = $type === QuestionType::TrueFalse;
        $essay = $type === QuestionType::Essay;
        $matching = $type === QuestionType::Matching;

        return [
            'name' => ['required', 'string', 'max:255'],
            'question_type' => ['required', Rule::enum(QuestionType::class)],
            'subject_id' => ['bail', 'nullable', 'ulid', Rule::exists('subjects', 'id')->where('organization_id', $organization->id)],
            'category_id' => ['bail', 'nullable', 'ulid', Rule::exists('question_categories', 'id')->where('organization_id', $organization->id)],
            'content_json' => ['required', 'array:type,content'],
            'general_feedback_json' => ['nullable', 'array:type,content'],
            'default_mark' => ['required', 'numeric', 'decimal:0,5', 'between:0.00001,99999'],
            'penalty' => ['required', 'numeric', 'decimal:0,5', 'between:0,1'],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'bloom_level' => ['nullable', Rule::in(['C1', 'C2', 'C3', 'C4', 'C5', 'C6'])],
            'version' => [Rule::requiredIf($requireVersion), 'nullable', 'integer', 'min:1'],
            'config' => ['required', 'array:shuffle_answers,correct_answer,case_sensitive,response_format,response_required,response_field_lines,attachments,grader_info,matching_pairs'],
            'config.shuffle_answers' => [Rule::requiredIf($multiple || $matching), 'boolean'],
            ...($matching ? [
                'config.matching_pairs' => ['required', 'array', 'list', 'between:3,12'],
                'config.matching_pairs.*' => ['required', 'array:left,right'],
                'config.matching_pairs.*.left' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
                'config.matching_pairs.*.right' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            ] : ['config.matching_pairs' => ['prohibited']]),
            'config.correct_answer' => [Rule::requiredIf($trueFalse), 'nullable', 'boolean'],
            'config.case_sensitive' => [Rule::requiredIf($short), 'boolean'],
            'config.response_format' => [Rule::requiredIf($essay), Rule::in(['editor', 'editorfilepicker', 'plain', 'monospaced'])],
            'config.response_required' => [Rule::requiredIf($essay), 'boolean'],
            'config.response_field_lines' => [Rule::requiredIf($essay), 'integer', Rule::in([5, 10, 15, 20, 25, 30, 35, 40])],
            'config.attachments' => [Rule::requiredIf($essay), 'integer', Rule::in([-1, 0, 1, 2, 3])],
            'config.grader_info' => ['nullable', 'string', 'max:5000'],
            'answers' => $essay || $matching ? ['prohibited'] : ['required', 'array', 'list', 'min:'.($short ? 1 : 2), 'max:12', ...($trueFalse ? ['size:2'] : [])],
            'answers.*' => ['required', 'array:answer_json,answer_text,fraction,feedback_json'],
            'answers.*.answer_json' => [Rule::requiredIf($multiple), 'nullable', 'array:type,content'],
            'answers.*.answer_text' => [Rule::requiredIf($short), 'nullable', 'string', 'max:255'],
            'answers.*.fraction' => [
                Rule::requiredIf($multiple || $short), 'nullable', 'numeric', 'decimal:0,5', $type === QuestionType::MultipleChoiceMultiple ? 'between:-100,100' : 'between:0,100',
            ],
            'answers.*.feedback_json' => ['nullable', 'array:type,content'],
        ];
    }
}
