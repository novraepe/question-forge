<?php

use App\Actions\Ai\AiGeneration;
use App\Actions\Ai\RunAiJob;
use App\Jobs\ProcessAiGenerationPart;
use App\Jobs\ProcessAiJob;
use App\Models\AiJob;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionType;
use App\Models\Subject;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

function configureAiAssistant(string $provider = 'openai'): string
{
    config()->set('inertia.ssr.enabled', false);
    config()->set('ai-assistant.provider', $provider);
    config()->set('ai-assistant.model', 'synthetic-model');
    config()->set('ai-assistant.key', 'private-test-token');
    config()->set('ai-assistant.base_url', 'https://model.example.test/v1');
    config()->set('ai-assistant.daily_organization_jobs', 50);
    config()->set('ai-assistant.daily_user_jobs', 15);
    Http::preventStrayRequests();

    return match ($provider) {
        'anthropic' => 'https://api.anthropic.com/v1/messages',
        'openai_compatible' => 'https://model.example.test/v1/chat/completions',
        default => 'https://api.openai.com/v1/chat/completions',
    };
}

function fakeAiResult(string $url, array $payload, bool $anthropic = false): void
{
    $text = json_encode($payload, JSON_THROW_ON_ERROR);

    Http::fake([$url => Http::response($anthropic ? [
        'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => $text]],
        'usage' => ['input_tokens' => 120, 'output_tokens' => 60],
    ] : [
        'choices' => [['finish_reason' => 'stop', 'message' => ['content' => $text, 'refusal' => null]]],
        'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 60],
    ])]);
}

function aiGenerationInput(Subject $subject, string $type = 'essay'): array
{
    return [
        'task' => 'generate',
        'subject_id' => $subject->id,
        'idempotency_key' => (string) Str::uuid(),
        'topic' => 'Bilangan bulat',
        'question_type' => $type,
        'count' => 1,
        'consent' => '1',
    ];
}

function aiGeneratedQuestion(array $changes = []): array
{
    return [
        ...[
            'name' => 'Bilangan dari AI',
            'prompt' => 'Jelaskan hubungan antara bilangan genap dan kelipatan dua.',
            'general_feedback' => 'Bilangan genap adalah kelipatan dua.',
            'answers' => [],
            'correct_answer' => null,
            'default_mark' => 1,
            'penalty' => 0,
            'difficulty' => 'medium',
            'bloom_level' => 'C2',
            'warnings' => [],
        ],
        ...$changes,
    ];
}

function aiSourceInput(Question $question, string $task): array
{
    return [
        'task' => $task,
        'question_id' => $question->id,
        'idempotency_key' => (string) Str::uuid(),
        'consent' => '1',
    ];
}

dataset('AI generated question types', [
    'single choice' => ['multiple_choice_single', 'openai', [['text' => '2', 'fraction' => 100, 'feedback' => 'Tepat'], ['text' => '3', 'fraction' => 0, 'feedback' => null]], null],
    'multiple choice' => ['multiple_choice_multiple', 'openai', [['text' => '2', 'fraction' => 50, 'feedback' => null], ['text' => '4', 'fraction' => 50, 'feedback' => null], ['text' => '3', 'fraction' => 0, 'feedback' => null]], null],
    'true false' => ['true_false', 'anthropic', [], false],
    'short answer' => ['short_answer', 'openai_compatible', [['text' => '2', 'fraction' => 100, 'feedback' => null]], null],
    'essay' => ['essay', 'openai', [], null],
]);

test('each generated type can be edited and explicitly saved as a draft', function (string $type, string $provider, array $answers, ?bool $correct) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant($provider);
    fakeAiResult($url, ['questions' => [aiGeneratedQuestion([
        'answers' => $answers,
        'correct_answer' => $correct,
        'penalty' => 0.33,
        'reference_status' => 'supported',
    ])]], $provider === 'anthropic');
    $submit = route('organizations.ai.store', $organization);
    $input = [...aiGenerationInput($subject, $type), 'reference' => 'Hubungi guru@example.test untuk referensi.'];

    $this->actingAs($teacher->user)->post($submit, $input)->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('completed')
        ->and($job->input_tokens)->toBe(120)
        ->and($job->output_tokens)->toBe(60)
        ->and($job->output_payload['candidates'][0]['errors'])->toBe([]);
    expect($organization->questions()->count())->toBe(0);
    expect(DB::table('ai_jobs')->where('id', $job->id)->value('input_payload'))->not->toContain('Bilangan bulat');
    $this->post($submit, $input)->assertRedirect(route('organizations.ai.show', [$organization, $job]));
    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($provider): bool {
        $context = $request['messages'][$provider === 'anthropic' ? 0 : 1]['content'];

        return str_contains($context, '[disamarkan]')
            && ! str_contains($context, 'guru@example.test')
            && ($provider === 'anthropic'
                ? $request->hasHeader('x-api-key', 'private-test-token') && $request['output_config']['format']['type'] === 'json_schema'
                : $request->hasHeader('Authorization', 'Bearer private-test-token') && $request['response_format']['json_schema']['strict']);
    });

    $args = [$organization, $job, 0];
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->component('organizations/ai/show')
            ->where('job.candidates.0.name', 'Bilangan dari AI')
            ->where('job.candidates.0.question_type', $type))
        ->assertDontSee('private-test-token');
    $this->get(route('organizations.ai.candidates.edit', $args))
        ->assertInertia(fn (Assert $page) => $page->component('organizations/questions/editor')
            ->where('aiCandidate.jobId', $job->id)->where('question.question_type', $type));
    $draftInput = [...$job->output_payload['candidates'][0]['draft'], 'name' => 'Soal diperiksa guru', 'status' => 'approved'];

    $this->postJson(route('organizations.ai.candidates.preview', $args), $draftInput)
        ->assertOk()->assertJsonPath('name', 'Soal diperiksa guru');

    $this->post(route('organizations.ai.candidates.store', $args), $draftInput)->assertRedirect();
    $question = $organization->questions()->sole();
    $this->post(route('organizations.ai.candidates.store', $args), $draftInput)
        ->assertRedirect(route('organizations.questions.show', [$organization, $question]));

    expect($question->status)->toBe('draft')
        ->and($question->name)->toBe('Soal diperiksa guru')
        ->and($question->subject_id)->toBe($subject->id)
        ->and($question->penalty)->toBe('0.00000')
        ->and($question->revisions()->count())->toBe(1)
        ->and($job->fresh()->accepted[0])->toBe($question->id)
        ->and($organization->questions()->count())->toBe(1);
})->with('AI generated question types');

test('schema errors and provider authentication failures are shown without exposing provider payloads', function (string $failure, string $code) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();

    if ($failure === 'schema') {
        fakeAiResult($url, ['questions' => [aiGeneratedQuestion(['default_mark' => '1', 'secret' => 'private-text'])]]);
    } elseif ($failure === 'authentication') {
        Http::fake([$url => Http::response(['error' => ['message' => 'private-text: private-test-token']], 401)]);
    } else {
        Http::fake([$url => Http::failedConnection('private-text: private-test-token')]);
    }

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiGenerationInput($subject))->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('failed')
        ->and($job->error_code)->toBe($code)
        ->and($job->output_payload)->toBeNull();
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertOk()->assertDontSee('private-test-token')->assertDontSee('private-text');
    Http::assertSentCount($failure === 'schema' ? 2 : 1);
})->with([['schema', 'invalid_schema'], ['authentication', 'authentication'], ['connection', 'connection']]);

test('an incomplete model answer is repaired before the teacher can save it', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    $answers = [
        ['text' => 'Benar', 'fraction' => null, 'feedback' => null],
        ['text' => 'Salah', 'fraction' => null, 'feedback' => null],
    ];
    $response = fn (array $answers): array => [
        'choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode([
            'questions' => [aiGeneratedQuestion(compact('answers'))],
        ], JSON_THROW_ON_ERROR)]]],
    ];
    $repaired = $answers;
    $repaired[0]['fraction'] = 100;
    $repaired[1]['fraction'] = 0;
    Http::fakeSequence($url)->push($response($answers))->push($response($repaired));

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiGenerationInput($subject, 'multiple_choice_single'))->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->generationReady())->toBeTrue();
    $candidate = $job->output_payload['candidates'][0];
    $this->post(route('organizations.ai.candidates.store', [$organization, $job, 0]), $candidate['draft'])->assertRedirect();
    expect($organization->questions()->sole()->answers()->pluck('fraction')->all())->toBe(['100.00000', '0.00000']);
    Http::assertSentCount(2);
});

test('teacher authorization consent scope quota and cancellation are enforced before work', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $peer = OrganizationUser::factory()->for($organization)->create();
    $reviewer = OrganizationUser::factory()->for($organization)->create(['role' => OrganizationRole::Reviewer]);
    $other = OrganizationUser::factory()->create();
    $subject = Subject::factory()->for($organization)->create();
    $outsideSubject = Subject::factory()->for($other->organization)->create();
    $url = configureAiAssistant();
    Http::fake([$url => Http::response()]);
    Queue::fake([ProcessAiGenerationPart::class]);
    config()->set('ai-assistant.daily_user_jobs', 1);
    config()->set('ai-assistant.daily_organization_jobs', 2);
    $submit = route('organizations.ai.store', $organization);
    $input = aiGenerationInput($subject);

    $this->actingAs($reviewer->user)->postJson($submit, $input)->assertForbidden();
    $this->actingAs($teacher->user)->postJson($submit, [...$input, 'consent' => false])
        ->assertUnprocessable()->assertJsonValidationErrors('consent');
    $this->postJson($submit, [...$input, 'subject_id' => $outsideSubject->id])
        ->assertUnprocessable()->assertJsonValidationErrors('subject_id');
    $this->post($submit, $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();

    Queue::assertPushedOn('ai', ProcessAiGenerationPart::class, fn (ProcessAiGenerationPart $task): bool => $task->aiJobId === $job->id);
    $this->post($submit, $input)->assertRedirect(route('organizations.ai.show', [$organization, $job]));
    $this->postJson($submit, aiGenerationInput($subject))->assertUnprocessable()->assertJsonValidationErrors('ai');
    $detail = route('organizations.ai.show', [$organization, $job]);
    $cancel = route('organizations.ai.cancel', [$organization, $job]);
    $this->actingAs($peer->user)->get($detail)->assertNotFound();
    $this->post($cancel)->assertNotFound();
    $this->actingAs($other->user)->get(route('organizations.ai.show', [$other->organization, $job]))->assertNotFound();
    $this->actingAs($teacher->user)->post($cancel)->assertRedirect();
    app()->call([new ProcessAiGenerationPart($job->id, 0, 0), 'handle']);

    expect($job->fresh()->status)->toBe('cancelled');
    Http::assertNothingSent();
    Queue::assertPushedTimes(ProcessAiGenerationPart::class, 1);
});

test('a missing provider allows browsing the assistant and blocks new jobs', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    configureAiAssistant();
    config()->set('ai-assistant.key', null);
    Queue::fake([ProcessAiGenerationPart::class]);

    $this->actingAs($teacher->user)->get(route('organizations.ai.index', $organization))
        ->assertInertia(fn (Assert $page) => $page->component('organizations/ai/index')->where('provider', null));
    $this->postJson(route('organizations.ai.store', $organization), aiGenerationInput($subject))
        ->assertUnprocessable()->assertJsonValidationErrors('ai');

    Queue::assertNothingPushed();
    expect($organization->aiJobs()->count())->toBe(0);
});

test('the database queue receives one job with only its identifier', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    Http::fake([$url => Http::response()]);
    config()->set('queue.default', 'database');
    $input = aiGenerationInput($subject);
    $submit = route('organizations.ai.store', $organization);

    $this->actingAs($teacher->user)->post($submit, $input)->assertRedirect();
    $this->post($submit, $input)->assertRedirect();

    $job = $organization->aiJobs()->sole();
    $queued = DB::table('jobs')->where('queue', 'ai')->sole();
    expect($job->status)->toBe('queued')
        ->and($queued->payload)->toContain($job->id)
        ->and($queued->payload)->not->toContain('Bilangan bulat', 'private-test-token');
    Http::assertNothingSent();
});

test('a suggestion can keep a private source image in the new draft', function () {
    Storage::fake('local');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $source = Question::factory()->for($organization)->create(['created_by' => $teacher->user_id]);
    $media = QuestionMedia::factory()->for($organization)->for($source)->create([
        'uploaded_by' => $teacher->user_id,
        'disk' => 'local',
    ]);
    Storage::disk('local')->put($media->path, 'synthetic image');
    $document = editorDocument('Jelaskan gambar pada soal ini.');
    $document['content'][] = ['type' => 'image', 'attrs' => ['mediaId' => $media->id, 'alt' => 'Ilustrasi']];
    $source->update(['content_json' => $document]);
    $url = configureAiAssistant();
    fakeAiResult($url, ['name' => 'Soal gambar', 'prompt' => 'Jelaskan ilustrasi di bawah.', 'difficulty' => null, 'warnings' => []]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiSourceInput($source, 'rewrite'))->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $draftInput = $job->output_payload['candidates'][0]['draft'];
    $this->post(route('organizations.ai.candidates.store', [$organization, $job, 0]), $draftInput)->assertRedirect();

    $draft = $organization->questions()->whereKeyNot($source->id)->sole();
    $copy = $draft->media()->sole();
    expect($copy->id)->not->toBe($media->id)
        ->and($copy->path)->toBe($media->path)
        ->and($draft->question_text)->toContain(route('organizations.question-media.show', [$organization, $copy], absolute: false));
    Http::assertSent(fn (Request $request): bool => ! str_contains($request['messages'][1]['content'], $media->id));
});

dataset('AI question suggestions', [
    'distractors' => ['distractors', ['distractors' => [['text' => '2', 'feedback' => null], ['text' => '5', 'feedback' => 'Lima ganjil.']], 'warnings' => []], 3],
    'feedback' => ['feedback', ['general_feedback' => 'Dua adalah kelipatan dua.', 'answer_feedback' => [['position' => 2, 'text' => 'Tiga adalah bilangan ganjil.']], 'warnings' => []], 2],
    'rewrite' => ['rewrite', ['name' => 'Redaksi baru', 'prompt' => 'Manakah bilangan yang habis dibagi dua?', 'difficulty' => 'hard', 'warnings' => []], 2],
    'bloom' => ['bloom', ['bloom_level' => 'C2', 'rationale' => 'Siswa menentukan bilangan genap.', 'warnings' => []], 2],
]);

test('suggestions use a source snapshot and retain existing fractions in the new draft', function (string $task, array $output, int $expectedCount) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $source = Question::factory()->for($organization)->create([
        'created_by' => $teacher->user_id, 'question_type' => QuestionType::MultipleChoiceSingle,
        'name' => 'Soal sumber', 'config_json' => ['shuffle_answers' => true],
    ]);
    foreach (['2', '3'] as $index => $text) {
        $source->answers()->create([
            'answer_text' => "<p>{$text}</p>", 'answer_json' => editorDocument($text),
            'fraction' => $index === 0 ? '100' : '0', 'sort_order' => $index,
        ]);
    }
    $url = configureAiAssistant();
    fakeAiResult($url, $output);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiSourceInput($source, $task))->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('completed')
        ->and($job->source_version)->toBe(1)
        ->and($job->output_payload['candidates'][0]['errors'])->toBe([]);
    $this->post(route('organizations.ai.candidates.store', [$organization, $job, 0]), $job->output_payload['candidates'][0]['draft'])->assertRedirect();
    $draft = $organization->questions()->whereKeyNot($source->id)->sole();

    expect($draft->answers()->count())->toBe($expectedCount)
        ->and($draft->answers()->pluck('fraction')->take(2)->all())->toBe(['100.00000', '0.00000'])
        ->and($source->fresh()->name)->toBe('Soal sumber')
        ->and($source->fresh()->version)->toBe(1);

    match ($task) {
        'distractors' => expect($draft->answers()->orderByDesc('sort_order')->get()->last()->fraction)->toBe('0.00000'),
        'feedback' => expect($draft->general_feedback)->toContain('Dua adalah kelipatan dua.'),
        'rewrite' => expect($draft->name)->toBe('Redaksi baru')->and($draft->difficulty)->toBe('hard'),
        'bloom' => expect($draft->bloom_level)->toBe('C2'),
    };
})->with('AI question suggestions');

test('analysis returns local similarity only for questions the teacher can view', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $html = '<p>Hitung jumlah bilangan genap kurang dari sepuluh.</p>';
    $source = Question::factory()->for($organization)->create(['created_by' => $teacher->user_id, 'question_text' => $html]);
    $similar = Question::factory()->for($organization)->create(['created_by' => $teacher->user_id, 'question_text' => $html]);
    $hidden = Question::factory()->for($organization)->create(['question_text' => $html]);
    $url = configureAiAssistant();
    fakeAiResult($url, [
        'summary' => 'Perjelas batas bilangan.',
        'findings' => [['category' => 'Redaksi', 'severity' => 'medium', 'message' => 'Batas bawah belum jelas.', 'suggestion' => 'Sebut bilangan positif.']],
        'warnings' => [],
    ]);

    $this->actingAs($teacher->user)->postJson(route('organizations.ai.store', $organization), aiSourceInput($hidden, 'analyze'))->assertNotFound();
    $this->post(route('organizations.ai.store', $organization), aiSourceInput($source, 'analyze'))->assertRedirect();

    $job = $organization->aiJobs()->sole();
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.report.findings.0.severity', 'medium')
            ->where('job.report.similar.0.id', $similar->id)->where('job.report.similar.0.score', 100)
            ->has('job.report.similar', 1)->has('job.candidates', 0));
    $this->get(route('organizations.ai.candidates.edit', [$organization, $job, 0]))->assertNotFound();
});

test('the retention command clears old payloads and keeps usage and draft references', function () {
    config()->set('ai-assistant.retention_days', 30);
    $question = Question::factory()->create();
    $old = AiJob::factory()->for($question->organization)->create([
        'status' => 'completed', 'finished_at' => now()->subDays(31),
        'input_payload' => ['topic' => 'old'], 'output_payload' => ['candidates' => []],
        'input_tokens' => 90, 'accepted' => [0 => $question->id],
    ]);
    $recent = AiJob::factory()->create([
        'status' => 'completed', 'finished_at' => now()->subDays(2),
        'input_payload' => ['topic' => 'new'], 'output_payload' => ['candidates' => []],
    ]);

    $this->artisan('questionforge:ai:prune')->assertSuccessful();

    expect($old->fresh()->status)->toBe('expired')
        ->and($old->fresh()->input_payload)->toBeNull()
        ->and($old->fresh()->output_payload)->toBeNull()
        ->and($old->fresh()->input_tokens)->toBe(90)
        ->and($old->fresh()->accepted[0])->toBe($question->id)
        ->and($recent->fresh()->input_payload)->toBe(['topic' => 'new']);
});

function aiCompositionInput(Subject $subject, array $rows): array
{
    $input = aiGenerationInput($subject);
    unset($input['question_type'], $input['count']);

    return [...$input, 'composition' => $rows];
}

function aiCompositionRow(string $type, string $difficulty, string $level, int $count): array
{
    return ['question_type' => $type, 'difficulty' => $difficulty, 'cognitive_level' => $level, 'count' => $count];
}

test('AI generation keeps the requested number of options when a multiple-choice draft is saved', function (QuestionType $type) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $fractions = $type === QuestionType::MultipleChoiceSingle ? [100, 0, 0, 0, 0] : [50, 50, 0, 0, 0];
    $answers = array_map(fn (int $index): array => [
        'text' => 'Jawaban '.($index + 1),
        'fraction' => $fractions[$index],
        'feedback' => null,
    ], array_keys($fractions));
    fakeAiResult(configureAiAssistant(), ['questions' => [
        aiGeneratedQuestion(['question_type' => $type->value, 'answers' => $answers]),
    ]]);
    $input = aiCompositionInput($subject, [
        [...aiCompositionRow($type->value, 'medium', 'lots', 1), 'option_count' => '5'],
    ]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();
    expect($job->input_payload['composition'][0]['option_count'])->toBe(5)
        ->and($job->status)->toBe('completed');
    Http::assertSent(fn (Request $request): bool => json_decode($request['messages'][1]['content'], true)['option_count'] === 5);
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.progress.rows.0.option_count', 5));
    $this->post(route('organizations.ai.candidates.bulk-draft', [$organization, $job]), ['candidate_indices' => [0]])
        ->assertRedirect();

    $question = $organization->questions()->sole();
    expect($question->answers()->orderBy('sort_order')->pluck('fraction')->map(fn (string $fraction): int => (int) $fraction)->all())
        ->toBe($fractions);
})->with([QuestionType::MultipleChoiceSingle, QuestionType::MultipleChoiceMultiple]);

test('Claude generation reads structured text after thinking blocks', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('anthropic');
    config()->set('ai-assistant.model', 'claude-sonnet-5-5');
    $question = aiGeneratedQuestion(['question_type' => 'essay']);
    Http::fake([$url => Http::response([
        'stop_reason' => 'end_turn',
        'content' => [
            ['type' => 'thinking', 'thinking' => '', 'signature' => 'synthetic-signature'],
            ['type' => 'text', 'text' => '{"questions":['],
            ['type' => 'text', 'text' => json_encode($question, JSON_THROW_ON_ERROR).']}'],
        ],
        'usage' => ['input_tokens' => 120, 'output_tokens' => 320],
    ])]);
    $input = aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'lots', 1)]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('completed')
        ->and($job->output_tokens)->toBe(320)
        ->and($job->output_payload['candidates'][0]['draft']['name'])->toBe($question['name']);
    Http::assertSentCount(1);
});

test('Claude generation reports why the output cannot be used', function (string $reason, array $content, string $message) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('anthropic');
    Http::fake([$url => Http::response(['stop_reason' => $reason, 'content' => $content])]);
    $input = aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'lots', 1)]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('failed')->and($job->output_payload)->toBeNull();
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.progress.rows.0.errors.0', $message));
    Http::assertSentCount(1);
})->with([
    'truncated JSON' => [
        'max_tokens',
        [['type' => 'text', 'text' => '{"questions":[']],
        'Jawaban Claude mencapai batas keluaran. Kurangi jumlah soal per komposisi atau ringkas cakupan materi.',
    ],
    'refusal' => [
        'refusal',
        [['type' => 'text', 'text' => 'Synthetic refusal.']],
        'Claude menolak permintaan. Periksa topik, instruksi, dan referensi yang dikirim.',
    ],
    'context window exceeded' => [
        'model_context_window_exceeded',
        [],
        'Cakupan materi dan referensi melebihi batas konteks Claude. Gunakan referensi yang lebih ringkas.',
    ],
    'completed without text' => [
        'end_turn',
        [['type' => 'thinking', 'thinking' => '', 'signature' => 'synthetic-signature']],
        'Provider tidak mengembalikan hasil terstruktur.',
    ],
]);

test('AI results with too few options fail their part and retain the option count on retry', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    $response = fn (int $count): array => [
        'choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['questions' => [
            aiGeneratedQuestion([
                'question_type' => 'multiple_choice_single',
                'answers' => array_map(fn (int $index): array => [
                    'text' => "Jawaban {$index}", 'fraction' => $index === 1 ? 100 : 0, 'feedback' => null,
                ], range(1, $count)),
            ]),
        ]], JSON_THROW_ON_ERROR)]]],
    ];
    Http::fake([$url => Http::sequence()->push($response(4))->push($response(4))->push($response(5))]);
    $input = aiCompositionInput($subject, [
        [...aiCompositionRow('multiple_choice_single', 'medium', 'lots', 1), 'option_count' => 5],
    ]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('failed')->and($job->output_payload)->toBeNull();
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('job.progress.rows.0.errors.0', 'AI menghasilkan 4 opsi. Jumlah yang diminta adalah 5.')
            ->where('job.can_retry', true));

    $this->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect();
    expect($job->refresh()->status)->toBe('completed')
        ->and($job->output_payload['candidates'][0]['draft']['answers'])->toHaveCount(5);
    Http::assertSentCount(3);
});

test('invalid option counts are rejected before AI generation', function (string $type, int $count) {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();
    $subject = Subject::factory()->for($teacher->organization)->create();
    $input = aiCompositionInput($subject, [
        [...aiCompositionRow($type, 'medium', 'lots', 1), 'option_count' => $count],
    ]);

    $this->actingAs($teacher->user)->postJson(route('organizations.ai.store', $teacher->organization), $input)
        ->assertJsonValidationErrors('composition.0.option_count');
    $this->assertDatabaseCount('ai_jobs', 0);
    Queue::assertNothingPushed();
})->with([
    'essay with an option count' => ['essay', 5],
    'too few options for multiple answers' => ['multiple_choice_multiple', 2],
    'more choices than the editor supports' => ['multiple_choice_single', 13],
]);

test('generation scales relative Bloom and difficulty weights to 100 and saves the resulting marks', function (array $rules, array $marks) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('openai_compatible');
    fakeAiResult($url, ['questions' => [
        aiGeneratedQuestion(['name' => 'Soal C4', 'question_type' => 'essay', 'bloom_level' => 'C4']),
        aiGeneratedQuestion(['name' => 'Soal C5', 'question_type' => 'essay', 'bloom_level' => 'C5']),
        aiGeneratedQuestion(['name' => 'Soal C6', 'question_type' => 'essay', 'bloom_level' => 'C6', 'default_mark' => -10]),
    ]]);
    $input = [
        ...aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'hots', 3)]),
        'mark_rules' => ['medium' => $rules, 'hard' => ['C6' => '8']],
    ];

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $jobRoute = [$organization, $job];

    expect($job->input_payload['mark_rules'])->toBe([
        'medium' => array_filter($rules),
        'hard' => ['C6' => '8'],
    ]);
    Http::assertNotSent(fn (Request $request): bool => str_contains($request['messages'][1]['content'], 'mark_rules')
        || str_contains($request['messages'][1]['content'], 'mark_total'));
    $this->get(route('organizations.ai.index', $organization))->assertInertia(fn (Assert $page) => $page
        ->where('markDefaults.total', 100)
        ->where('markDefaults.weights.medium.C6', 7));
    $this->get(route('organizations.ai.show', $jobRoute))->assertInertia(fn (Assert $page) => $page
        ->where('job.mark_total', 100)
        ->where('job.candidates.0.default_mark', $marks[0])
        ->where('job.candidates.1.default_mark', $marks[1])
        ->where('job.candidates.2.default_mark', $marks[2]));

    $this->post(route('organizations.ai.candidates.store', [...$jobRoute, 0]), $job->output_payload['candidates'][0]['draft'])
        ->assertRedirect();
    $this->post(route('organizations.ai.candidates.bulk-draft', $jobRoute), ['candidate_indices' => [1, 2]])
        ->assertRedirect();

    expect($organization->questions()->orderBy('name')->get()->pluck('default_mark', 'name')->all())->toBe([
        'Soal C4' => $marks[0],
        'Soal C5' => $marks[1],
        'Soal C6' => $marks[2],
    ]);
})->with([
    'custom weights with a blank cell using its default' => [
        ['C4' => '3', 'C5' => '4.125', 'C6' => ''], ['21.23894', '29.20354', '49.55752'],
    ],
    'very small weights still receive positive marks' => [
        ['C4' => '0.00001', 'C5' => '99999', 'C6' => '0.00001'], ['0.00001', '99.99998', '0.00001'],
    ],
]);

test('generation rejects invalid mark rules before enqueuing work', function (array $markRules, string $field) {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $input = [
        ...aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'hots', 1)]),
        'mark_rules' => $markRules,
    ];

    $this->actingAs($teacher->user)->postJson(route('organizations.ai.store', $organization), $input)
        ->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('ai_jobs', 0);
    Queue::assertNothingPushed();
})->with([
    'unknown difficulty' => [['expert' => ['C1' => '1']], 'mark_rules'],
    'unknown Bloom level' => [['easy' => ['C7' => '1']], 'mark_rules.easy'],
    'excess decimal digits' => [['easy' => ['C1' => '0.123456']], 'mark_rules.easy.C1'],
    'zero mark' => [['easy' => ['C1' => '0']], 'mark_rules.easy.C1'],
    'above maximum' => [['easy' => ['C1' => '100000']], 'mark_rules.easy.C1'],
    'text mark' => [['easy' => ['C1' => 'satu']], 'mark_rules.easy.C1'],
]);

test('a 40-question mixed composition uses bounded database jobs and one unit of request quota', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('openai_compatible');
    config()->set('queue.default', 'database');
    Http::fake([$url => function (Request $request) {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $questions = [];
        foreach (range($context['first_question_number'], $context['first_question_number'] + $context['count'] - 1) as $number) {
            $question = aiGeneratedQuestion([
                'name' => "Soal {$number}", 'question_type' => $context['question_type'],
                'difficulty' => $context['difficulty'], 'bloom_level' => $context['allowed_bloom_levels'][0],
            ]);
            if ($context['question_type'] === 'matching') {
                $question['penalty'] = 0.33;
                $question['matching_pairs'] = [
                    ['left' => 'Indonesia', 'right' => 'Jakarta'],
                    ['left' => 'Thailand', 'right' => 'Bangkok'],
                    ['left' => 'Filipina', 'right' => 'Manila'],
                ];
            }
            $questions[] = $question;
        }

        return Http::response([
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['questions' => $questions], JSON_THROW_ON_ERROR)]]],
            'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 60],
        ]);
    }]);

    $input = aiCompositionInput($subject, [
        aiCompositionRow('essay', 'hard', 'lots', 17),
        aiCompositionRow('matching', 'easy', 'hots', 23),
    ]);
    $submit = route('organizations.ai.store', $organization);
    $this->actingAs($teacher->user)->post($submit, $input)->assertRedirect();
    $this->post($submit, $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $this->assertDatabaseCount('jobs', 9);
    Http::assertNothingSent();

    $queue = Queue::connection('database');
    while ($queued = $queue->pop('ai')) {
        $queued->fire();
        $queued->delete();
    }
    Http::assertSentCount(9);
    Http::assertNotSent(function (Request $request): bool {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);

        return $context['count'] > 5 || str_contains($request['messages'][1]['content'], 'guru@example.test');
    });
    $job->refresh();
    expect($job->status)->toBe('completed')
        ->and($job->input_tokens)->toBe(1080)
        ->and($job->output_tokens)->toBe(540)
        ->and($job->output_payload['candidates'])->toHaveCount(40);
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('job.progress.total', 40)
            ->where('job.progress.rows.0.completed', 17)
            ->where('job.progress.rows.1.completed', 23)
            ->where('job.candidates.16.bloom_level', 'C1')
            ->where('job.candidates.17.difficulty', 'easy')
            ->where('job.candidates.17.bloom_level', 'C4')
            ->where('job.candidates.17.answer_summary.1', '1–C, 2–B, 3–A')
            ->where('job.candidates.39.name', 'Soal 40'));
    $this->get(route('organizations.ai.index', $organization))
        ->assertInertia(fn (Assert $page) => $page->where('usage.user.jobs', 1)->where('usage.organization.jobs', 1));

    $candidate = [$organization, $job, 17];
    $this->get(route('organizations.ai.candidates.edit', $candidate))
        ->assertInertia(fn (Assert $page) => $page->where('question.config.matching_pairs.0.right', 'Jakarta'));
    $draft = $job->output_payload['candidates'][17]['draft'];
    $this->postJson(route('organizations.ai.candidates.preview', $candidate), $draft)
        ->assertOk()->assertJsonPath('config_json.matching_pairs.2.left', 'Filipina');
    $indices = range(0, 39);
    $bulk = route('organizations.ai.candidates.bulk-draft', [$organization, $job]);
    $this->post($bulk, ['candidate_indices' => $indices])
        ->assertRedirect(route('organizations.ai.show', [$organization, $job]))
        ->assertInertiaFlash('aiBulkDraft', ['saved' => $indices, 'already_saved' => [], 'skipped' => []]);
    $saved = $organization->questions()->findOrFail($job->refresh()->accepted[17]);
    expect($saved->config_json['matching_pairs'])->toBe($draft['config']['matching_pairs'])
        ->and($saved->config_json['shuffle_answers'])->toBeTrue()
        ->and($saved->penalty)->toBe('0.00000');
    $this->post(route('organizations.ai.candidates.store', $candidate), $draft)
        ->assertRedirect(route('organizations.questions.show', [$organization, $saved]));
    $this->post($bulk, ['candidate_indices' => $indices])
        ->assertInertiaFlash('aiBulkDraft', ['saved' => [], 'already_saved' => $indices, 'skipped' => []]);
    expect($organization->questions()->count())->toBe(40)
        ->and($organization->questions()->where('status', 'draft')->count())->toBe(40);
});

test('bulk drafting and package downloads wait for every slot even when some candidates are valid', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $candidate = ['draft' => essayDraft(), 'warnings' => ['Periksa konteks soal.'], 'errors' => []];
    $job = AiJob::factory()->for($organization)->create([
        'user_id' => $teacher->user_id,
        'status' => 'processing',
        'input_payload' => ['context' => ['count' => 2]],
        'output_payload' => ['candidates' => [$candidate]],
    ]);
    $show = route('organizations.ai.show', [$organization, $job]);
    $bulk = route('organizations.ai.candidates.bulk-draft', [$organization, $job]);
    $this->actingAs($teacher->user)->postJson(route('organizations.ai.candidates.store', [$organization, $job, 0]), essayDraft())
        ->assertUnprocessable()->assertJsonValidationErrors('ai');

    $this->postJson($bulk, ['candidate_indices' => [0]])->assertUnprocessable()->assertJsonValidationErrors('ai');
    $this->get(route('organizations.ai.download-rtf', [$organization, $job]))->assertNotFound();
    $this->get(route('organizations.ai.download-template', [$organization, $job, 'docx']))->assertNotFound();
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('job.valid_count', 1)->where('job.requested_count', 2)->where('job.package_ready', false));
    expect($organization->questions()->count())->toBe(0);
});

test('bulk drafting validates candidate indices and scopes jobs to the teacher and organization', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $colleague = OrganizationUser::factory()->for($organization)->create();
    $foreign = OrganizationUser::factory()->create();
    $candidate = ['draft' => essayDraft(), 'warnings' => [], 'errors' => []];
    $job = AiJob::factory()->for($organization)->create([
        'user_id' => $teacher->user_id, 'status' => 'completed',
        'output_payload' => ['candidates' => [$candidate]],
    ]);
    $bulk = route('organizations.ai.candidates.bulk-draft', [$organization, $job]);

    $this->actingAs($colleague->user)->postJson($bulk, ['candidate_indices' => [0]])->assertNotFound();
    $this->actingAs($foreign->user)->postJson(route('organizations.ai.candidates.bulk-draft', [$foreign->organization, $job]), [
        'candidate_indices' => [0],
    ])->assertNotFound();
    $this->actingAs($teacher->user);
    foreach ([[0, 0], [-1], [40], ['0.5']] as $indices) {
        $this->postJson($bulk, ['candidate_indices' => $indices])->assertUnprocessable();
    }
    $this->postJson($bulk, ['candidate_indices' => [1 => 0]])->assertJsonValidationErrors('candidate_indices');
    $this->postJson($bulk, ['candidate_indices' => range(0, 40)])->assertJsonValidationErrors('candidate_indices');
    $job->update(['task' => 'rewrite']);
    $this->postJson($bulk, ['candidate_indices' => [0]])->assertNotFound();
    expect($organization->questions()->count())->toBe(0);
});

test('composition validation rejects invalid totals and allocations before creating a request', function (array $rows, string $field) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    Http::fake([$url => Http::response()]);
    $this->actingAs($teacher->user)->postJson(route('organizations.ai.store', $organization), aiCompositionInput($subject, $rows))
        ->assertUnprocessable()->assertJsonValidationErrors($field);
    $this->assertDatabaseCount('ai_jobs', 0);
    Http::assertNothingSent();
})->with([
    'over forty' => [[aiCompositionRow('essay', 'easy', 'lots', 40), aiCompositionRow('essay', 'easy', 'hots', 1)], 'composition'],
    'no rows' => [[], 'composition'],
    'duplicate combination' => [[aiCompositionRow('essay', 'easy', 'lots', 1), aiCompositionRow('essay', 'easy', 'lots', 2)], 'composition.1.question_type'],
    'zero questions' => [[aiCompositionRow('essay', 'easy', 'lots', 0)], 'composition.0.count'],
    'invalid difficulty' => [[aiCompositionRow('essay', 'simple', 'lots', 1)], 'composition.0.difficulty'],
    'invalid cognitive level' => [[aiCompositionRow('essay', 'easy', 'C2', 1)], 'composition.0.cognitive_level'],
]);

test('completed parts keep their indexes when a failed or cancelled part is retried', function (bool $retry) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('openai_compatible');
    Queue::fake();
    $valid = aiGeneratedQuestion(['question_type' => 'essay', 'bloom_level' => 'C5']);
    $response = fn (array $questions): array => [
        'choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(compact('questions'), JSON_THROW_ON_ERROR)]]],
        'usage' => ['prompt_tokens' => 120, 'completion_tokens' => 60],
    ];
    Http::fake([$url => function (Request $request) use ($valid, $response, $retry) {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $question = [...$valid, 'difficulty' => $context['difficulty']];
        if ($retry && $context['first_question_number'] === 1 && Http::recorded()->count() <= 2) {
            $question['bloom_level'] = 'C3';
        }

        return Http::response($response([$question]));
    }]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), [
        ...aiCompositionInput($subject, [
            aiCompositionRow('essay', 'medium', 'hots', 1),
            aiCompositionRow('essay', 'hard', 'hots', 1),
        ]),
        'mark_rules' => ['medium' => ['C5' => '3'], 'hard' => ['C5' => '7']],
    ])->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $work = Queue::pushed(ProcessAiGenerationPart::class);
    $second = $work[1];
    $first = $work[0];
    $generation = app(AiGeneration::class);

    // Simulate a later slot completing first.
    $second->handle($generation);
    $draft = $job->refresh()->output_payload['candidates'][1]['draft'];
    $args = [$organization, $job, 1];
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('job.candidates.0.index', 1)
            ->where('job.candidates.0.default_mark', null)
            ->where('job.status', 'processing'));
    $this->postJson(route('organizations.ai.candidates.store', $args), $draft)->assertUnprocessable();

    if (! $retry) {
        $this->from(route('organizations.ai.show', [$organization, $job]))
            ->post(route('organizations.ai.cancel', [$organization, $job]))->assertRedirect();
        $first->handle($generation);
        expect($job->refresh()->status)->toBe('cancelled');
        Http::assertSentCount(1);
        $show = route('organizations.ai.show', [$organization, $job]);
        $resume = route('organizations.ai.retry', [$organization, $job]);
        $this->get($show)->assertInertia(fn (Assert $page) => $page->where('job.can_retry', true));

        $this->post($resume)->assertRedirect($show);
        $this->postJson($resume)->assertUnprocessable();
        $first->handle($generation);
        $first->failed(null);
        Queue::assertPushed(ProcessAiGenerationPart::class, 3);
        Queue::pushed(ProcessAiGenerationPart::class)->last()->handle($generation);

        expect($job->refresh()->status)->toBe('completed')
            ->and($job->output_payload['candidates'][1]['draft'])->toBe([...$draft, 'default_mark' => '70'])
            ->and($job->output_payload['candidates'][0]['draft']['default_mark'])->toBe('30')
            ->and($job->input_tokens)->toBe(240);
        Http::assertSentCount(2);
    } else {
        $first->handle($generation);
        Queue::pushed(ProcessAiGenerationPart::class)->last()->handle($generation);
        expect($job->refresh()->status)->toBe('completed_with_warnings')
            ->and(array_keys($job->output_payload['candidates']))->toBe([1]);
        $this->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect();
        $first->failed(null); // A message from the original attempt must not touch the new round.
        Queue::pushed(ProcessAiGenerationPart::class)->last()->handle($generation);
        $second->handle($generation);
        expect($job->refresh()->status)->toBe('completed')
            ->and(array_keys($job->output_payload['candidates']))->toBe([0, 1])
            ->and($job->output_payload['candidates'][0]['draft']['default_mark'])->toBe('30')
            ->and($job->output_payload['candidates'][1]['draft'])->toBe([...$draft, 'default_mark' => '70'])
            ->and($job->input_tokens)->toBe(480);
        Http::assertSentCount(4);
    }

    $draft = $job->output_payload['candidates'][1]['draft'];
    $this->post(route('organizations.ai.candidates.store', $args), $draft)->assertRedirect();
    $question = $organization->questions()->sole();
    $this->post(route('organizations.ai.candidates.store', $args), $draft)
        ->assertRedirect(route('organizations.questions.show', [$organization, $question]));
})->with(['retry' => true, 'cancel' => false]);

test('resuming ignores a response still in flight and keeps the original input', function () {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    $input = [
        ...aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'lots', 1)]),
        'topics' => [['id' => 1, 'name' => 'Jaringan komputer', 'scope' => 'Fungsi switch']],
        'reference_sources' => [['text' => 'Referensi jaringan.', 'topic_id' => 1]],
    ];
    unset($input['topic']);
    $input['composition'][0]['topic_id'] = 1;
    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)
        ->assertRedirect()->assertSessionHasNoErrors();
    $job = $organization->aiJobs()->sole();
    $generation = app(AiGeneration::class);
    $previousWork = Queue::pushed(ProcessAiGenerationPart::class)->sole();
    $contexts = [];
    Http::fake([$url => function (Request $request) use ($organization, $job, &$contexts) {
        $contexts[] = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $initial = count($contexts) === 1;
        if ($initial) {
            $this->post(route('organizations.ai.cancel', [$organization, $job]))->assertRedirect();
            $this->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect();
        }
        $question = aiGeneratedQuestion([
            'question_type' => 'essay', 'name' => $initial ? 'Hasil lama' : 'Hasil dari lanjutan', 'reference_status' => 'supported',
        ]);

        return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => [
            'content' => json_encode(['questions' => [$question]], JSON_THROW_ON_ERROR),
        ]]]]);
    }]);

    $previousWork->handle($generation);
    expect($job->refresh()->status)->toBe('queued')->and($job->output_payload)->toBeNull();
    Queue::pushed(ProcessAiGenerationPart::class)->last()->handle($generation);

    expect($contexts[1])->toBe($contexts[0])
        ->and($contexts[1]['references'])->toContain('Referensi jaringan.')
        ->and($job->refresh()->status)->toBe('completed')
        ->and($job->output_payload['candidates'][0]['draft']['name'])->toBe('Hasil dari lanjutan');
    Http::assertSentCount(2);
});

test('the owner can continue a cancelled generation saved without composition', function () {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    fakeAiResult(configureAiAssistant(), ['questions' => [aiGeneratedQuestion()]]);
    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiGenerationInput($subject))->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $job->update(['generation_parts' => null]);
    $this->post(route('organizations.ai.cancel', [$organization, $job]))->assertRedirect();
    $show = route('organizations.ai.show', [$organization, $job]);
    $resume = route('organizations.ai.retry', [$organization, $job]);
    $otherTeacher = OrganizationUser::factory()->for($organization)->create();

    $this->actingAs($otherTeacher->user)->post($resume)->assertNotFound();
    $this->actingAs($teacher->user)->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('job.status', 'cancelled')->where('job.can_retry', true));
    $this->post($resume)->assertRedirect($show);
    $original = new ProcessAiJob($job->id);
    $original->handle(app(RunAiJob::class));
    $original->failed(null);
    Http::assertNothingSent();
    Queue::pushed(ProcessAiGenerationPart::class)->last()->handle(app(AiGeneration::class));

    expect($job->refresh()->status)->toBe('completed')->and($job->output_payload['candidates'])->toHaveCount(1);
    Http::assertSentCount(1);
});

test('a part fails when the provider returns a different count type or difficulty', function (array $changes, int $returned) {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('openai_compatible');
    Http::fake([$url => fn () => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(['questions' => array_fill(0, $returned === 1 ? 3 : $returned, aiGeneratedQuestion([
        'question_type' => 'essay', ...$changes,
    ]))], JSON_THROW_ON_ERROR)]]]])]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiCompositionInput($subject, [
        aiCompositionRow('essay', 'medium', 'lots', 2),
    ]))->assertRedirect();

    $job = $organization->aiJobs()->sole();
    expect($job->status)->toBe('failed')
        ->and($job->output_payload)->toBeNull()
        ->and($job->generationReady())->toBeFalse();
    $this->get(route('organizations.ai.show', [$organization, $job]))
        ->assertInertia(fn (Assert $page) => $page->where('job.progress.rows.0.failed', 2)->where('job.can_retry', true));

    $this->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect();
    $this->postJson(route('organizations.ai.retry', [$organization, $job]))->assertUnprocessable();
    Http::assertSentCount(3);
})->with([
    'count' => [[], 1],
    'type' => [['question_type' => 'short_answer'], 2],
    'difficulty' => [['difficulty' => 'hard'], 2],
]);

test('a temporary provider failure retries only its part on the database queue', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('openai_compatible');
    config()->set('queue.default', 'database');
    Http::fakeSequence($url)
        ->pushStatus(429)
        ->push([
            'choices' => [['finish_reason' => 'stop', 'message' => [
                'content' => json_encode(['questions' => [aiGeneratedQuestion(['question_type' => 'essay'])]], JSON_THROW_ON_ERROR),
            ]]],
        ]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiCompositionInput($subject, [
        aiCompositionRow('essay', 'medium', 'lots', 1),
    ]))->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $worker = app('queue.worker');
    $options = new WorkerOptions(sleep: 0);

    $worker->runNextJob('database', 'ai', $options);
    expect($job->refresh()->status)->toBe('processing')
        ->and($job->output_payload)->toBeNull();
    $this->assertDatabaseHas('jobs', ['queue' => 'ai', 'attempts' => 1]);

    $this->travel(6)->seconds();
    $worker->runNextJob('database', 'ai', $options);
    $this->travelBack();
    expect($job->refresh()->status)->toBe('completed')
        ->and($job->output_payload['candidates'])->toHaveCount(1);
    $this->assertDatabaseCount('jobs', 0);
    Http::assertSentCount(2);
});

test('Claude parts that reach the output limit split on the database queue until each response fits', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('anthropic');
    config()->set('queue.default', 'database');
    $requests = [];
    Http::fake([$url => function (Request $request) use (&$requests) {
        $context = json_decode($request['messages'][0]['content'], true, flags: JSON_THROW_ON_ERROR);
        $number = $context['first_question_number'];
        $requests[] = [$number, $context['count']];

        return Http::response($context['count'] > 1
            ? ['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"questions":[']]]
            : ['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => json_encode([
                'questions' => [aiGeneratedQuestion(['name' => "Soal {$number}", 'question_type' => 'essay', 'difficulty' => $context['difficulty']])],
            ], JSON_THROW_ON_ERROR)]]]);
    }]);
    $input = aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'lots', 3), aiCompositionRow('essay', 'easy', 'lots', 1)]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $worker = app('queue.worker');
    $options = new WorkerOptions(sleep: 0);
    for ($request = 0; $request < 6; $request++) {
        $worker->runNextJob('database', 'ai', $options);
    }

    expect($requests)->toBe([[1, 3], [4, 1], [1, 1], [2, 2], [2, 1], [3, 1]])
        ->and($job->refresh()->status)->toBe('completed')
        ->and(array_column(array_column($job->output_payload['candidates'], 'draft'), 'name'))->toBe(['Soal 1', 'Soal 2', 'Soal 3', 'Soal 4']);
    $this->assertDatabaseCount('jobs', 0);
});

test('previously retried Claude parts can be recovered with smaller requests after hitting the output limit', function () {
    Queue::fake();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant('anthropic');
    $input = aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'lots', 5)]);
    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), $input)->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $job->update(['status' => 'failed', 'generation_parts' => [[
        ...$job->generation_parts[0], 'status' => 'failed', 'round' => 1, 'retried_failure' => true,
        'error' => 'Jawaban Claude mencapai batas keluaran. Kurangi jumlah soal per komposisi atau ringkas cakupan materi.',
    ]]]);
    Http::fake([$url => function (Request $request) {
        $context = json_decode($request['messages'][0]['content'], true, flags: JSON_THROW_ON_ERROR);
        $questions = array_fill(0, $context['count'], aiGeneratedQuestion(['question_type' => 'essay']));

        return Http::response(['stop_reason' => 'end_turn', 'content' => [[
            'type' => 'text', 'text' => json_encode(compact('questions'), JSON_THROW_ON_ERROR),
        ]]]);
    }]);
    $show = route('organizations.ai.show', [$organization, $job]);
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('job.can_retry', true));

    $this->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect($show);
    expect(array_column($job->refresh()->generation_parts, 'count'))->toBe([2, 3]);
    $generation = app(AiGeneration::class);
    foreach (Queue::pushed(ProcessAiGenerationPart::class, fn (ProcessAiGenerationPart $part): bool => $part->round === 2) as $work) {
        $work->handle($generation);
    }

    expect($job->refresh()->status)->toBe('completed')->and($job->output_payload['candidates'])->toHaveCount(5);
    Http::assertSentCount(2);
});

test('generation defaults penalty to zero and regenerates only invalid positions before unlocking the package', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    Queue::fake();
    $attempts = [];
    Http::fake([$url => function (Request $request) use (&$attempts) {
        $context = json_decode($request['messages'][1]['content'], true, flags: JSON_THROW_ON_ERROR);
        $attempts[] = [$context['first_question_number'], $context['count']];
        $question = aiGeneratedQuestion(['question_type' => 'essay', 'penalty' => 0.3333333, 'default_mark' => 1.1234567]);
        $questions = count($attempts) === 1
            ? [$question, [...$question, 'difficulty' => 'hard'], [...$question, 'name' => 'Soal ketiga']]
            : [[...$question, 'name' => 'Soal perbaikan']];

        return Http::response(['choices' => [['finish_reason' => 'stop', 'message' => [
            'content' => json_encode(compact('questions'), JSON_THROW_ON_ERROR),
        ]]]]);
    }]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), [
        ...aiCompositionInput($subject, [aiCompositionRow('essay', 'medium', 'lots', 3)]),
        'mark_rules' => ['medium' => ['C2' => '2.25']],
    ])->assertRedirect();
    $job = $organization->aiJobs()->sole();
    $handler = app(AiGeneration::class);
    Queue::pushed(ProcessAiGenerationPart::class)->sole()->handle($handler);
    $job->refresh();
    expect($job->validGenerationCount())->toBe(2)->and($job->generationReady())->toBeFalse()
        ->and(array_keys($job->output_payload['candidates']))->toBe([0, 2]);
    $candidate = $job->output_payload['candidates'][0]['draft'];
    expect($candidate['penalty'])->toBe('0')->and($candidate['default_mark'])->toBe('2.25');
    $show = route('organizations.ai.show', [$organization, $job]);
    $download = route('organizations.ai.download-template', [$organization, $job, 'docx']);
    $save = route('organizations.ai.candidates.bulk-draft', [$organization, $job]);
    $this->get($download)->assertNotFound();
    $this->postJson($save, ['candidate_indices' => [0, 2]])->assertJsonValidationErrors('ai');

    Queue::pushed(ProcessAiGenerationPart::class)->last()->handle($handler);

    expect($attempts)->toBe([[1, 3], [2, 1]])
        ->and($job->refresh()->generationReady())->toBeTrue()
        ->and($job->output_payload['candidates'][0]['draft'])->toBe([...$candidate, 'default_mark' => '33.33334'])
        ->and($job->output_payload['candidates'][1]['draft']['name'])->toBe('Soal perbaikan')
        ->and($job->output_payload['candidates'][1]['draft']['default_mark'])->toBe('33.33333')
        ->and($job->output_payload['candidates'][1]['draft']['penalty'])->toBe('0')
        ->and($job->output_payload['candidates'][2]['draft']['name'])->toBe('Soal ketiga');
    $this->get($show)->assertInertia(fn (Assert $page) => $page->where('job.package_ready', true));
    $this->get($download)->assertDownload();
    $this->post($save, ['candidate_indices' => [0, 1, 2]])->assertInertiaFlash('aiBulkDraft.saved', [0, 1, 2]);
});

test('repairing historical decimal errors keeps valid candidates and opens the full package without a provider call', function () {
    config()->set('inertia.ssr.enabled', false);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    Http::preventStrayRequests();
    Queue::fake();
    $valid = ['draft' => [...essayDraft(), 'subject_id' => $subject->id], 'errors' => [], 'warnings' => []];
    $invalid = [
        ...$valid, 'draft' => [...$valid['draft'], 'penalty' => '0.3333333'],
        'errors' => ['penalty' => 'The penalty field must have 0-5 decimal places.'],
    ];
    $job = AiJob::factory()->for($organization)->create([
        'user_id' => $teacher->user_id, 'status' => 'completed', 'finished_at' => now(),
        'input_payload' => ['subject_id' => $subject->id, 'context' => ['count' => 2, 'question_type' => 'essay', 'topic' => 'Matematika']],
        'output_payload' => ['candidates' => [$valid, $invalid]],
    ]);
    $show = route('organizations.ai.show', [$organization, $job]);
    $this->actingAs($teacher->user)->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('job.can_repair', true)->where('job.package_ready', false));
    $this->get(route('organizations.ai.download-rtf', [$organization, $job]))->assertNotFound();

    $this->post(route('organizations.ai.retry', [$organization, $job]))->assertRedirect($show);

    expect($job->refresh()->generationReady())->toBeTrue()
        ->and($job->output_payload['candidates'][0])->toBe($valid)
        ->and($job->output_payload['candidates'][1]['draft']['penalty'])->toBe('0.33333');
    $this->get(route('organizations.ai.download-rtf', [$organization, $job]))->assertDownload();
    Queue::assertNothingPushed();
    Http::assertNothingSent();
});
