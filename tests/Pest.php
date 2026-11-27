<?php

use App\Models\QuestionType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

function editorDocument(string $text): array
{
    return [
        'type' => 'doc',
        'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => $text]]]],
    ];
}

function essayDraft(): array
{
    return [
        'name' => 'Draf Matematika',
        'question_type' => QuestionType::Essay->value,
        'content_json' => editorDocument('Jelaskan jawaban Anda.'),
        'general_feedback_json' => editorDocument('Tinjau kembali hasilnya.'),
        'default_mark' => '2.5',
        'penalty' => '0.33333',
        'difficulty' => 'medium',
        'bloom_level' => 'C3',
        'config' => [
            'response_format' => 'plain',
            'response_required' => false,
            'response_field_lines' => 15,
            'attachments' => 2,
            'grader_info' => 'Nilai penalaran dan contoh.',
        ],
        'answers' => [],
    ];
}
