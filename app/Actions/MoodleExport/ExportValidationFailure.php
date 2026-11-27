<?php

namespace App\Actions\MoodleExport;

use App\Models\Question;
use RuntimeException;

class ExportValidationFailure extends RuntimeException
{
    /** @param list<array{question_id: string|null, name: string|null, field: string, message: string}> $issues */
    public function __construct(public readonly array $issues)
    {
        parent::__construct('Preflight ekspor Moodle gagal.');
    }

    /** @return array{question_id: string|null, name: string|null, field: string, message: string} */
    public static function issue(string $field, string $message, ?Question $question = null): array
    {
        return ['question_id' => $question?->id, 'name' => $question?->name, 'field' => $field, 'message' => $message];
    }
}
