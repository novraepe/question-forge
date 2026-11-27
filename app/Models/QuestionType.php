<?php

namespace App\Models;

enum QuestionType: string
{
    case MultipleChoiceSingle = 'multiple_choice_single';
    case MultipleChoiceMultiple = 'multiple_choice_multiple';
    case TrueFalse = 'true_false';
    case ShortAnswer = 'short_answer';
    case Essay = 'essay';

    public function isMultipleChoice(): bool
    {
        return $this === self::MultipleChoiceSingle || $this === self::MultipleChoiceMultiple;
    }
}
