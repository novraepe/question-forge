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
        return array_values(array_diff(array_column(self::cases(), 'value'), [self::Matching->value]));
    }

    public function isMultipleChoice(): bool
    {
        return $this === self::MultipleChoiceSingle || $this === self::MultipleChoiceMultiple;
    }
}
