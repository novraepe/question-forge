<?php

namespace App\Http\Requests\Organizations;

use App\Models\Organization;
use App\Models\Question;
use App\Models\QuestionType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SaveQuestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $question = $this->route('question');

        if ($question instanceof Question) {
            Gate::authorize('update', $question);
        } else {
            Gate::authorize('create', [Question::class, $this->route('organization')]);
        }

        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        /** @var Organization $organization */
        $organization = $this->route('organization');
        $questionType = $this->input('question_type');
        $type = is_string($questionType) ? QuestionType::tryFrom($questionType) : null;
        $multiple = $type?->isMultipleChoice() === true;
        $short = $type === QuestionType::ShortAnswer;
        $trueFalse = $type === QuestionType::TrueFalse;
        $essay = $type === QuestionType::Essay;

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
            'version' => [Rule::requiredIf($this->route('question') instanceof Question), 'nullable', 'integer', 'min:1'],
            'config' => ['required', 'array:shuffle_answers,correct_answer,case_sensitive,response_format,response_required,response_field_lines,attachments,grader_info'],
            'config.shuffle_answers' => [Rule::requiredIf($multiple), 'boolean'],
            'config.correct_answer' => [Rule::requiredIf($trueFalse), 'boolean'],
            'config.case_sensitive' => [Rule::requiredIf($short), 'boolean'],
            'config.response_format' => [Rule::requiredIf($essay), Rule::in(['editor', 'editorfilepicker', 'plain', 'monospaced'])],
            'config.response_required' => [Rule::requiredIf($essay), 'boolean'],
            'config.response_field_lines' => [Rule::requiredIf($essay), 'integer', Rule::in([5, 10, 15, 20, 25, 30, 35, 40])],
            'config.attachments' => [Rule::requiredIf($essay), 'integer', Rule::in([-1, 0, 1, 2, 3])],
            'config.grader_info' => ['nullable', 'string', 'max:5000'],
            'answers' => $essay ? ['prohibited'] : ['required', 'array', 'list', 'min:'.($short ? 1 : 2), 'max:12', ...($trueFalse ? ['size:2'] : [])],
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
