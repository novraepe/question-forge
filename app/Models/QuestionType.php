<?php

namespace App\Models;

enum QuestionType: string
{
    case MultipleChoiceSingle = 'multiple_choice_single';
    case MultipleChoiceMultiple = 'multiple_choice_multiple';
    case TrueFalse = 'true_false';
    case ShortAnswer = 'short_answer';
    case Essay = 'essay';
    case Matching = 'matching';

    /** @return list<string> */
    public static function documentImportValues(): array
    {
        return array_column(self::cases(), 'value');
    }

    public function isMultipleChoice(): bool
    {
        return $this === self::MultipleChoiceSingle || $this === self::MultipleChoiceMultiple;
    }
}
