<?php

use App\Models\OrganizationUser;
use App\Models\Question;
use App\Models\QuestionMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('an image stays private and is attached when referenced in a draft', function () {
    Storage::fake('local');

    $author = OrganizationUser::factory()->create();
    $organization = $author->organization;
    $otherTeacher = OrganizationUser::factory()->for($organization)->create();
    $this->actingAs($author->user);

    $upload = $this->post(route('organizations.question-media.store', $organization), [
        'image' => UploadedFile::fake()->image('diagram.png', 60, 60),
    ], ['Accept' => 'application/json'])->assertCreated();
    $media = QuestionMedia::query()->findOrFail($upload->json('id'));
    $url = $upload->json('url');

    expect($media->original_name)->toBe('diagram.png')
        ->and($media->mime_type)->toBe('image/png')
        ->and($media->question_id)->toBeNull()
        ->and($media->path)->not->toContain('diagram.png');
    Storage::disk('local')->assertExists($media->path);

    $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->actingAs($otherTeacher->user)->get($url)->assertNotFound();
    $this->actingAs($author->user);

    $input = [
        ...essayDraft(),
        'content_json' => [
            'type' => 'doc',
            'content' => [['type' => 'image', 'attrs' => ['mediaId' => $media->id, 'src' => 'https://example.test/forged.png', 'alt' => 'Diagram']]],
        ],
    ];

    $this->postJson(route('organizations.questions.preview', $organization), $input)
        ->assertOk()->assertJsonPath('content_json.content.0.attrs.src', $url);
    expect($media->fresh()->question_id)->toBeNull();

    $this->post(route('organizations.questions.store', $organization), $input)->assertRedirect();
    $question = $organization->questions()->sole();
    expect($media->fresh()->question_id)->toBe($question->id);

    $this->get($url)->assertOk();
    $this->actingAs($otherTeacher->user)->get($url)->assertNotFound();
    $this->postJson(route('organizations.questions.store', $organization), $input)->assertUnprocessable()->assertJsonValidationErrors('media');
});

test('unmanaged and cross organization images cannot be embedded', function () {
    $author = OrganizationUser::factory()->create();
    $media = QuestionMedia::factory()->create(['uploaded_by' => $author->user_id]);
    $this->actingAs($author->user);

    $payload = essayDraft();
    $payload['content_json']['content'] = [['type' => 'image', 'attrs' => ['mediaId' => $media->id, 'src' => '/external.png']]];
    $this->postJson(route('organizations.questions.preview', $author->organization), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('media');

    unset($payload['content_json']['content'][0]['attrs']['mediaId']);
    $this->postJson(route('organizations.questions.store', $author->organization), $payload)
        ->assertUnprocessable()->assertJsonValidationErrors('content_json');
});

test('upload rejects SVG and images with out of range dimensions', function () {
    Storage::fake('local');

    $author = OrganizationUser::factory()->create();
    $this->actingAs($author->user);
    $url = route('organizations.question-media.store', $author->organization);

    foreach ([UploadedFile::fake()->create('shape.svg', 1, 'image/svg+xml'), UploadedFile::fake()->image('wide.png', 4097, 10)] as $file) {
        $this->post($url, ['image' => $file], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('image');
    }

    $this->assertDatabaseCount('question_media', 0);
});

test('pruning only removes expired uploads that are not attached', function () {
    Storage::fake('local');

    $question = Question::factory()->create();
    $pending = QuestionMedia::factory()->create();
    $expired = QuestionMedia::factory()->create(['created_at' => now()->subDays(2)]);
    $attached = QuestionMedia::factory()->for($question->organization)->create([
        'question_id' => $question->id, 'created_at' => now()->subDays(2),
    ]);

    foreach ([$pending, $expired, $attached] as $media) {
        Storage::disk('local')->put($media->path, 'sample');
    }

    $this->artisan('questionforge:media:prune')->assertSuccessful();

    $this->assertModelMissing($expired);
    $this->assertModelExists($pending);
    $this->assertModelExists($attached);
    Storage::disk('local')->assertMissing($expired->path);
    Storage::disk('local')->assertExists([$pending->path, $attached->path]);
});
