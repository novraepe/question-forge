<?php

use App\Models\ExportJob;
use App\Models\ImportBatch;
use App\Models\OrganizationUser;
use App\Models\Question;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

test('operations report distinguishes ready delayed and reserved database jobs', function () {
    $this->freezeTime();
    config()->set('queue.default', 'database');
    $now = now()->getTimestamp();
    DB::table('jobs')->insert([
        ['queue' => 'imports', 'payload' => 'private test payload', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now - 42, 'created_at' => $now - 50],
        ['queue' => 'imports', 'payload' => '{}', 'attempts' => 0, 'reserved_at' => null, 'available_at' => $now + 30, 'created_at' => $now - 7],
        ['queue' => 'imports', 'payload' => '{}', 'attempts' => 1, 'reserved_at' => $now, 'available_at' => $now - 8, 'created_at' => $now - 8],
    ]);
    ExportJob::factory()->create(['status' => 'failed', 'updated_at' => now()->subHours(2)]);
    ExportJob::factory()->create(['status' => 'failed', 'updated_at' => now()->subDays(2)]);

    expect(Artisan::call('questionforge:ops:check', ['--json' => true]))->toBe(0);
    $output = Artisan::output();
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);

    expect($report['status'])->toBe('ok')
        ->and($report['queues']['imports'])->toBe([
            'total' => 3, 'ready' => 1, 'reserved' => 1, 'delayed' => 1, 'oldest_ready_seconds' => 42,
        ])
        ->and($report['queues']['ai']['oldest_ready_seconds'])->toBeNull()
        ->and($report['failed_last_24h']['exports'])->toBe(1)
        ->and($output)->not->toContain('private test payload');
});

test('completed imports expire without deleting images attached to questions or pending review sources', function () {
    Storage::fake('local');
    $this->freezeTime();
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $docx = base_path('tests/Fixtures/document-import/rich-content.docx');
    $rtf = base_path('tests/Fixtures/document-import/golden-template.rtf');
    $store = route('organizations.imports.store', $organization);

    $this->actingAs($teacher->user)->post($store, [
        'document' => new UploadedFile($docx, 'done.docx', test: true),
    ])->assertRedirect();
    $batch = $organization->imports()->sole();
    $item = $batch->items()->sole();
    $assetId = array_key_first($batch->assets);
    $asset = $batch->assets[$assetId];
    $this->post(route('organizations.imports.confirm', [$organization, $batch]), [
        'items' => [['id' => $item->id, 'version' => $item->version]],
    ])->assertRedirect();
    $question = $organization->questions()->sole();
    $media = $question->media()->sole();
    $orphan = "question-imports/{$organization->id}/{$batch->id}/previous/image.png";
    Storage::disk('local')->put($orphan, 'temporary image');

    $this->post($store, [
        'document' => new UploadedFile($rtf, 'pending.rtf', test: true),
    ])->assertRedirect();
    $pending = $organization->imports()->whereKeyNot($batch->id)->sole();
    $failed = ImportBatch::factory()->for($organization)->create([
        'uploaded_by' => $teacher->user_id, 'status' => 'failed',
    ]);
    Storage::disk('local')->put($failed->file_path, 'failed file');

    $this->travel(31)->days();
    $this->artisan('questionforge:imports:prune')->assertSuccessful();
    $this->artisan('questionforge:imports:prune')->assertSuccessful();

    expect($batch->fresh()->purged_at)->not->toBeNull()
        ->and($item->fresh()->parsed_payload)->toBe([])
        ->and($item->fresh()->raw_content)->toBe([])
        ->and($item->fresh()->question_id)->toBe($question->id)
        ->and($pending->fresh()->purged_at)->toBeNull();
    Storage::disk('local')->assertMissing([$batch->file_path, $failed->file_path, $orphan]);
    Storage::disk('local')->assertExists([$asset['path'], $pending->file_path]);
    $this->get(route('organizations.imports.show', [$organization, $batch]))
        ->assertInertia(fn (Assert $page) => $page->has('batch.purged_at')
            ->where('items.data.0.prompt', '')->where('items.data.0.question_id', $question->id));
    $this->get(route('organizations.question-media.show', [$organization, $media]))->assertOk();
    $this->postJson(route('organizations.imports.retry', [$organization, $failed]))
        ->assertUnprocessable()->assertJsonValidationErrors('import');
});

test('the import upload rolls back when its database queue insert fails', function () {
    Storage::fake('local');
    config()->set('queue.default', 'database');
    config()->set('queue.connections.database.table', 'missing_jobs_table');
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $fixture = base_path('tests/Fixtures/document-import/golden-template.rtf');

    $this->actingAs($teacher->user)->postJson(route('organizations.imports.store', $organization), [
        'document' => new UploadedFile($fixture, 'test.rtf', test: true),
    ])->assertUnprocessable()->assertJsonValidationErrors('document');

    expect($organization->imports()->count())->toBe(0);
    Storage::disk('local')->assertDirectoryEmpty('question-imports');
});

test('an alias for public storage is rejected for question media imports and exports', function () {
    $teacher = OrganizationUser::factory()->create();
    $organization = $teacher->organization;
    $question = Question::factory()->for($organization)->create(['created_by' => $teacher->user_id]);
    config()->set([
        'filesystems.disks.exposed' => ['driver' => 'local', 'root' => public_path('test-media')],
        'filesystems.question_media_disk' => 'exposed',
        'document-import.disk' => 'exposed',
        'moodle-export.disk' => 'exposed',
    ]);
    $fixture = base_path('tests/Fixtures/document-import/golden-template.rtf');
    $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEklEQVR4nGNwaFA4c+M/A4QCAChFBu/tnMzEUAAAAASUVORK5CYII=', true);

    $this->actingAs($teacher->user)->postJson(route('organizations.question-media.store', $organization), [
        'image' => UploadedFile::fake()->createWithContent('test.png', $image),
    ])->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->postJson(route('organizations.imports.store', $organization), [
        'document' => new UploadedFile($fixture, 'test.rtf', test: true),
    ])->assertUnprocessable()->assertJsonValidationErrors('document');
    $this->postJson(route('organizations.exports.store', $organization), [
        'mode' => 'selection', 'question_ids' => [$question->id],
    ])->assertUnprocessable()->assertJsonValidationErrors('export');

    expect($organization->questionMedia()->count())->toBe(0)
        ->and($organization->imports()->count())->toBe(0)
        ->and($organization->exportJobs()->count())->toBe(0);
});
