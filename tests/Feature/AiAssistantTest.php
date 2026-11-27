<?php

use App\Jobs\ProcessAiJob;
use App\Models\AiJob;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Question;
use App\Models\QuestionMedia;
use App\Models\QuestionType;
use App\Models\Subject;
use Illuminate\Http\Client\Request;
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
        'reference' => 'Hubungi guru@example.test untuk referensi.',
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
    fakeAiResult($url, ['questions' => [aiGeneratedQuestion(['answers' => $answers, 'correct_answer' => $correct])]], $provider === 'anthropic');
    $submit = route('organizations.ai.store', $organization);
    $input = aiGenerationInput($subject, $type);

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
    Http::assertSentCount(1);
})->with([['schema', 'invalid_schema'], ['authentication', 'authentication'], ['connection', 'connection']]);

test('an incomplete model answer stays a candidate until the teacher supplies the key', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    $url = configureAiAssistant();
    fakeAiResult($url, ['questions' => [aiGeneratedQuestion([
        'answers' => [['text' => 'Benar', 'fraction' => null, 'feedback' => null], ['text' => 'Salah', 'fraction' => null, 'feedback' => null]],
    ])]]);

    $this->actingAs($teacher->user)->post(route('organizations.ai.store', $organization), aiGenerationInput($subject, 'multiple_choice_single'))->assertRedirect();

    $job = $organization->aiJobs()->sole();
    $candidate = $job->output_payload['candidates'][0];
    expect($candidate['errors'])->toHaveKey('answers.0.fraction')
        ->and($candidate['draft']['answers'][0]['fraction'])->toBe('');
    $save = route('organizations.ai.candidates.store', [$organization, $job, 0]);
    $this->postJson($save, $candidate['draft'])->assertUnprocessable()->assertJsonValidationErrors('answers.0.fraction');

    $candidate['draft']['answers'][0]['fraction'] = '100';
    $candidate['draft']['answers'][1]['fraction'] = '0';
    $this->post($save, $candidate['draft'])->assertRedirect();

    expect($organization->questions()->sole()->answers()->pluck('fraction')->all())->toBe(['100.00000', '0.00000']);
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
    Queue::fake([ProcessAiJob::class]);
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

    Queue::assertPushedOn('ai', ProcessAiJob::class, fn (ProcessAiJob $task): bool => $task->aiJobId === $job->id);
    $this->post($submit, $input)->assertRedirect(route('organizations.ai.show', [$organization, $job]));
    $this->postJson($submit, aiGenerationInput($subject))->assertUnprocessable()->assertJsonValidationErrors('ai');
    $detail = route('organizations.ai.show', [$organization, $job]);
    $cancel = route('organizations.ai.cancel', [$organization, $job]);
    $this->actingAs($peer->user)->get($detail)->assertNotFound();
    $this->post($cancel)->assertNotFound();
    $this->actingAs($other->user)->get(route('organizations.ai.show', [$other->organization, $job]))->assertNotFound();
    $this->actingAs($teacher->user)->post($cancel)->assertRedirect();
    app()->call([new ProcessAiJob($job->id), 'handle']);

    expect($job->fresh()->status)->toBe('cancelled');
    Http::assertNothingSent();
    Queue::assertPushedTimes(ProcessAiJob::class, 1);
});

test('a missing provider allows browsing the assistant and blocks new jobs', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $subject = Subject::factory()->for($organization)->create();
    configureAiAssistant();
    config()->set('ai-assistant.key', null);
    Queue::fake([ProcessAiJob::class]);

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
