<?php

use App\Actions\MoodleExport\RunMoodleExport;
use App\Jobs\ProcessMoodleExport;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use App\Models\Question;
use Illuminate\Process\PendingProcess;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function quizPackageSettings(OrganizationUser $teacher): array
{
    return [
        'enabled' => true, 'base_url' => 'https://moodle.example.test/lms',
        'courses' => [['id' => 42, 'name' => 'Matematika', 'teacher_ids' => [$teacher->id]]],
    ];
}

function quizPackageInput(array $ids, array $versions): array
{
    return [
        'course_id' => 42, 'title' => 'Ulangan Matematika', 'maximum_grade' => '100',
        'request_key' => bin2hex(random_bytes(16)), 'question_ids' => $ids, 'question_versions' => $versions,
    ];
}

test('teachers can build an ordered quiz package with the selected scale and download it only while assigned', function (string $branch, string $exporterVersion) {
    Storage::fake('local');
    config()->set('moodle-export.quiz_packages', true);
    config()->set('moodle-export.builder_config', __FILE__);
    config()->set('moodle-export.builder_branch', $branch);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['moodle_quiz' => quizPackageSettings($teacher)]]);
    $first = [...essayDraft(), 'name' => 'Pertama', 'default_mark' => '2'];
    $second = [...essayDraft(), 'name' => 'Kedua', 'default_mark' => '3'];
    $this->actingAs($teacher->user);
    foreach ([$first, $second] as $draft) {
        $this->post(route('organizations.questions.store', $organization), $draft)->assertRedirect();
    }
    $questions = $organization->questions()->orderBy('name')->get();
    $input = [...quizPackageInput($questions->modelKeys(), [1, 1]), 'question_marks' => ['20', '10.125']];
    $artifact = gzencode('Moodle package from the builder test double');
    Process::fake(function (PendingProcess $process) use ($artifact, $branch) {
        $request = json_decode($process->input, true, flags: JSON_THROW_ON_ERROR);
        $xml = simplexml_load_file($request['xml']);
        $nodes = $xml->xpath('/quiz/question[not(@type="category")]');
        expect($request['title'])->toBe('Ulangan Matematika')
            ->and($request['branch'])->toBe($branch)
            ->and($request['maximum_grade'])->toBe('100')
            ->and($request['count'])->toBe(2)
            ->and($request['marks'])->toBe([20, 10.125])
            ->and(array_map(fn ($item) => (string) $item->name->text, $nodes))->toBe(['Kedua', 'Pertama'])
            ->and(array_map(fn ($item) => (float) $item->defaultgrade, $nodes))->toBe([3.0, 2.0]);
        file_put_contents($request['output'], $artifact);

        return Process::result();
    });
    $store = route('organizations.exports.store-package', $organization);
    $this->post($store, $input)->assertRedirect();
    $job = $organization->exportJobs()->sole();
    expect(array_column($job->selection, 'mark'))->toBe(['20', '10.125']);
    expect($questions->first()->refresh()->default_mark)->toBe('3.00000');
    $show = route('organizations.exports.show', [$organization, $job]);
    $this->post($store, $input)->assertRedirect($show);
    Process::assertRanTimes(fn () => true, 1);
    $this->get($show)->assertInertia(fn (Assert $page) => $page
        ->where('job.format', 'moodle_mbz')->where('job.quiz.course_id', 42)->where('job.quiz.maximum_grade', '100')
        ->where('job.exporter_version', $exporterVersion));
    $download = route('organizations.exports.download', [$organization, $job]);
    $response = $this->get($download)->assertDownload("questionforge-{$job->id}.mbz")->assertHeader('Cache-Control', 'no-store, private');
    expect($response->streamedContent())->toBe($artifact);

    $settings = quizPackageSettings($teacher);
    $settings['courses'][0]['teacher_ids'] = [];
    $organization->update(['settings' => ['moodle_quiz' => $settings]]);
    $this->get($download)->assertNotFound();
})->with([
    'Moodle 3.11' => ['311', 'moodle-3.11-mbz-v1'],
    'Moodle 5.1' => ['501', 'moodle-5.1-mbz-v1'],
]);

test('custom quiz marks require one valid value per selected question', function () {
    Queue::fake();
    config()->set('moodle-export.quiz_packages', true);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['moodle_quiz' => quizPackageSettings($teacher)]]);
    $questions = Question::factory()->count(2)->for($organization)->create(['created_by' => $teacher->user_id]);
    $input = quizPackageInput($questions->modelKeys(), [1, 1]);
    $store = route('organizations.exports.store-package', $organization);

    $this->actingAs($teacher->user)->postJson($store, [...$input, 'question_marks' => ['1']])
        ->assertJsonValidationErrors('question_marks');
    $this->postJson($store, [...$input, 'question_marks' => ['0', '0.123456']])
        ->assertJsonValidationErrors(['question_marks.0', 'question_marks.1']);

    $this->assertDatabaseCount('export_jobs', 0);
    Queue::assertNothingPushed();
});

test('only organization admins can assign their own teachers to Moodle courses', function () {
    config()->set('moodle-export.quiz_packages', true);
    $admin = OrganizationUser::factory()->create(['role' => OrganizationRole::Administrator]);
    $organization = $admin->organization;
    $teacher = OrganizationUser::factory()->for($organization)->create();
    $foreignTeacher = OrganizationUser::factory()->create();
    $update = route('organizations.exports.moodle-settings.update', $organization);
    $settings = quizPackageSettings($teacher);
    $this->actingAs($teacher->user)->patchJson($update, $settings)->assertForbidden();
    $this->actingAs($admin->user)->patchJson($update, quizPackageSettings($foreignTeacher))
        ->assertJsonValidationErrors('courses.0.teacher_ids.0');
    $this->patch($update, $settings)->assertRedirect();
    $this->actingAs($teacher->user)->get(route('organizations.questions.index', $organization))
        ->assertInertia(fn (Assert $page) => $page->where('moodleCourses', [['id' => 42, 'name' => 'Matematika']]));
    $teacher->delete();
    $this->actingAs($admin->user)->get(route('organizations.exports.moodle-settings.show', $organization))
        ->assertInertia(fn (Assert $page) => $page->where('settings.courses.0.teacher_ids', []));
});

test('the package confirmation can load matching questions across Bank Soal pages', function () {
    config()->set('moodle-export.quiz_packages', true);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['moodle_quiz' => quizPackageSettings($teacher)]]);
    Question::factory()->count(16)->for($organization)->create(['created_by' => $teacher->user_id, 'name' => 'Waves']);
    Question::factory()->for($organization)->create(['created_by' => $teacher->user_id, 'name' => 'Electricity']);

    $this->actingAs($teacher->user)->get(route('organizations.questions.index', [$organization, 'q' => 'Waves']))
        ->assertInertia(fn (Assert $page) => $page->has('questions.data', 15)->missing('moodleQuizQuestions')
            ->reloadOnly('moodleQuizQuestions', fn (Assert $partial) => $partial
                ->has('moodleQuizQuestions.questions', 16)
                ->where('moodleQuizQuestions.questions.0.name', 'Waves')
                ->where('moodleQuizQuestions.overLimit', false)));
});

test('quiz packaging rejects unassigned courses and a version changed before submission or in the queue', function () {
    Queue::fake();
    Process::fake();
    config()->set('moodle-export.quiz_packages', true);
    config()->set('queue.default', 'database');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['moodle_quiz' => quizPackageSettings($teacher)]]);
    $this->actingAs($teacher->user)->post(route('organizations.questions.store', $organization), essayDraft())->assertRedirect();
    $question = $organization->questions()->sole();
    $input = quizPackageInput([$question->id], [1]);
    $store = route('organizations.exports.store-package', $organization);
    $this->postJson($store, [...$input, 'course_id' => 8])->assertJsonValidationErrors('course_id');
    $this->postJson($store, [...$input, 'question_versions' => [2]])->assertJsonValidationErrors('question_ids');

    $this->post($store, $input)->assertRedirect();
    $question->update(['version' => 2]);
    $work = Queue::pushed(ProcessMoodleExport::class)->sole();
    expect($work->connection)->toBe('moodle-packages')->and($work->queue)->toBe('moodle-packages');
    $work->handle(app(RunMoodleExport::class));
    $job = $organization->exportJobs()->sole();
    expect($job->status)->toBe('failed')->and($job->errors[0]['question_id'])->toBe($question->id);
    Process::assertNothingRan();
});

test('a temporary builder failure retries the same database job and stores one package', function () {
    Storage::fake('local');
    config()->set('queue.default', 'database');
    config()->set('moodle-export.quiz_packages', true);
    config()->set('moodle-export.builder_config', __FILE__);
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $organization->update(['settings' => ['moodle_quiz' => quizPackageSettings($teacher)]]);
    $this->actingAs($teacher->user)->post(route('organizations.questions.store', $organization), essayDraft())->assertRedirect();
    $question = $organization->questions()->sole();
    $this->post(route('organizations.exports.store-package', $organization), quizPackageInput([$question->id], [1]))->assertRedirect();
    $job = $organization->exportJobs()->sole();
    $attempts = 0;
    Process::fake(function (PendingProcess $process) use (&$attempts) {
        if (++$attempts === 1) {
            return Process::result(exitCode: 1);
        }

        $request = json_decode($process->input, true, flags: JSON_THROW_ON_ERROR);
        expect($request['marks'])->toBe([2.5]);
        file_put_contents($request['output'], gzencode('Completed package'));

        return Process::result();
    });
    $worker = app('queue.worker');
    $options = new WorkerOptions(sleep: 0);
    $worker->runNextJob('moodle-packages', 'moodle-packages', $options);
    expect($job->refresh()->status)->toBe('processing')->and($job->file_path)->toBeNull();
    $this->travel(6)->seconds();
    $worker->runNextJob('moodle-packages', 'moodle-packages', $options);
    $this->travelBack();
    expect($job->refresh()->status)->toBe('completed_with_warnings')
        ->and($organization->exportJobs()->count())->toBe(1);
    expect(Storage::disk('local')->allFiles())->toBe([$job->file_path]);
});
