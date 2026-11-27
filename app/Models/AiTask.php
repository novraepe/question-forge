<?php

namespace App\Models;

enum AiTask: string
{
    case Generate = 'generate';
    case Distractors = 'distractors';
    case Feedback = 'feedback';
    case Rewrite = 'rewrite';
    case Bloom = 'bloom';
    case Analyze = 'analyze';
}
