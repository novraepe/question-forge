<?php

namespace App\Actions\MoodleExport;

use App\Models\ExportJob;
use Illuminate\Support\Facades\Process;
use RuntimeException;

class BuildMoodleQuizPackage
{
    public static function version(): string
    {
        return match (config('moodle-export.builder_branch')) {
            '311' => 'moodle-3.11-mbz-v1',
            '501' => 'moodle-5.1-mbz-v1',
            default => throw new RuntimeException('Unsupported Moodle builder branch.'),
        };
    }

    /** @param list<float> $marks */
    public function handle(ExportJob $job, string $xml, string $output, array $marks): void
    {
        $moodle = config('moodle-export.builder_config');
        if (! is_string($moodle) || ! is_readable($moodle) || $job->quiz_settings === null) {
            throw new ExportValidationFailure([
                ExportValidationFailure::issue('builder', 'Pembuat paket Moodle belum dikonfigurasi. Hubungi administrator.'),
            ]);
        }

        $result = Process::timeout(135)->quietly()->input(json_encode([
            'job' => $job->id, 'xml' => $xml, 'output' => $output,
            'title' => $job->quiz_settings['title'], 'maximum_grade' => $job->quiz_settings['maximum_grade'],
            'count' => $job->question_count, 'branch' => config('moodle-export.builder_branch'), 'marks' => $marks,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))->run([
            config('moodle-export.builder_php'), resource_path('moodle/build-quiz-package.php'), $moodle,
        ]);

        if ($result->failed()) {
            throw new RuntimeException('The Moodle builder could not create the quiz package.');
        }
    }
}
