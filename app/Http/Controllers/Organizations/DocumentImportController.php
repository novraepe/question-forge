<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\DocumentImport\ImportDrafts;
use App\Actions\DocumentImport\ManageDocumentImports;
use App\Actions\DocumentImport\ParseDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\ConfirmImportRequest;
use App\Http\Requests\Organizations\SaveImportItemRequest;
use App\Http\Requests\Organizations\StoreImportBatchRequest;
use App\Models\ImportBatch;
use App\Models\ImportItem;
use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\Question;
use App\Models\QuestionType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentImportController extends Controller
{
    public function index(Request $request, Organization $organization): Response
    {
        Gate::authorize('create', [Question::class, $organization]);
        $isAdmin = $organization->roleOf($request->user()) === OrganizationRole::Administrator;

        return Inertia::render('organizations/imports/index', [
            'imports' => $organization->imports()
                ->when(! $isAdmin, fn ($query) => $query->where('uploaded_by', $request->user()->id))
                ->latest()->orderByDesc('id')->paginate(15, ['id', 'original_filename', 'status', 'file_type', 'total_questions']),
            'maxUploadMb' => min((int) config('document-import.max_upload_mb'), UploadedFile::getMaxFilesize() / 1024 ** 2),
            'canUseAi' => $organization->allowsImportAi(),
        ]);
    }

    public function store(StoreImportBatchRequest $request, Organization $organization, ManageDocumentImports $imports): RedirectResponse
    {
        $document = $request->file('document');
        abort_unless($document instanceof UploadedFile, 422);
        $batch = $imports->start($organization, $request->user(), $document, $request->boolean('allow_ai'));

        return to_route('organizations.imports.show', [$organization, $batch]);
    }

    public function show(Organization $organization, ImportBatch $import, ParseDocument $parser): Response
    {
        Gate::authorize('view', $import);

        return Inertia::render('organizations/imports/show', [
            'batch' => $import->only(['id', 'original_filename', 'status', 'file_type', 'total_questions', 'parsed_questions',
                'failed_questions', 'warnings', 'error_summary', 'parser_version']),
            'items' => $import->items()->orderBy('source_order')->paginate(12)
                ->through(fn (ImportItem $item): array => $this->itemSummary($item, $parser)),
        ]);
    }

    public function edit(Request $request, Organization $organization, ImportBatch $import, ImportItem $item): Response|RedirectResponse
    {
        Gate::authorize('view', $import);
        abort_unless($import->status === 'preview_ready' && ! in_array($item->status, ['confirmed', 'rejected'], true), 404);
        $payload = $item->parsed_payload;
        $rawType = $payload['question_type'] ?? $request->string('type')->toString();
        $type = QuestionType::tryFrom($rawType);

        if ($type === null) {
            return to_route('organizations.imports.show', [$organization, $import]);
        }

        $initial = $this->initialPayload($payload, $type);

        return Inertia::render('organizations/questions/editor', [
            'question' => [...$initial, 'id' => $item->id, 'version' => $item->version],
            'importItem' => ['batchId' => $import->id, 'id' => $item->id, 'sourceOrder' => $item->source_order,
                'evidence' => mb_substr((string) ($item->raw_content['text'] ?? ''), 0, 2400), 'warnings' => $item->warnings, 'errors' => (object) $item->errors],
            'subjects' => $organization->subjects()->orderBy('name')->get(['id', 'name', 'is_active']),
            'categories' => $organization->categories()->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'parent_id', 'is_active']),
        ]);
    }

    public function update(SaveImportItemRequest $request, Organization $organization, ImportBatch $import, ImportItem $item, ManageDocumentImports $imports): RedirectResponse
    {
        $imports->correct($organization, $import, $item, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koreksi disimpan. Pilih item untuk dikonfirmasi.']);

        return to_route('organizations.imports.show', [$organization, $import]);
    }

    public function preview(SaveImportItemRequest $request, Organization $organization, ImportBatch $import, ImportItem $item, ManageDocumentImports $imports, ImportDrafts $drafts): JsonResponse
    {
        $imports->requireEditable($import, $item);
        $prepared = $drafts->prepare($import, $request->user(), $request->validated());

        return response()->json([...$prepared['attributes'], 'answers' => $prepared['answers']]);
    }

    public function confirm(ConfirmImportRequest $request, Organization $organization, ImportBatch $import, ManageDocumentImports $imports): RedirectResponse
    {
        $versions = [];
        foreach ($request->validated('items') as $selection) {
            $versions[strtolower($selection['id'])] = (int) $selection['version'];
        }
        $count = $imports->confirm($organization, $import, $request->user(), $versions);
        Inertia::flash('toast', ['type' => 'success', 'message' => $count === 0 ? 'Pilihan ini sudah dikonfirmasi.' : "{$count} soal disimpan sebagai draf."]);

        return back();
    }

    public function reject(Request $request, Organization $organization, ImportBatch $import, ImportItem $item, ManageDocumentImports $imports): RedirectResponse
    {
        Gate::authorize('view', $import);
        $request->validate(['version' => ['required', 'integer', 'min:1']]);
        $imports->reject($organization, $import, $item, $request->user(), $request->integer('version'));

        return back();
    }

    public function retry(Request $request, Organization $organization, ImportBatch $import, ManageDocumentImports $imports): RedirectResponse
    {
        $imports->retry($organization, $import, $request->user());

        return back();
    }

    public function cancel(Request $request, Organization $organization, ImportBatch $import, ManageDocumentImports $imports): RedirectResponse
    {
        $imports->cancel($organization, $import, $request->user());

        return back();
    }

    public function image(Organization $organization, ImportBatch $import, string $asset): StreamedResponse
    {
        Gate::authorize('view', $import);
        $image = ($import->assets ?? [])[strtolower($asset)] ?? null;
        abort_if($image === null, 404);
        $disk = Storage::disk($import->disk);
        abort_unless($disk->exists($image['path']), 404);

        return $disk->response($image['path'], basename($image['path']), [
            'Content-Type' => $image['mime'], 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function template(Organization $organization, string $format): BinaryFileResponse
    {
        Gate::authorize('create', [Question::class, $organization]);

        return response()->download(resource_path("templates/import/questionforge.{$format}"));
    }

    /** @return array<string, mixed> */
    private function itemSummary(ImportItem $item, ParseDocument $parser): array
    {
        $payload = $item->parsed_payload;
        $type = $payload['question_type'] ?? null;
        $key = $payload['config']['correct_answer'] ?? null;
        $answers = $type === QuestionType::TrueFalse->value
            ? ($key === null ? [] : [['text' => $key ? 'Benar' : 'Salah', 'fraction' => '100']])
            : array_map(fn (array $answer): array => [
                'text' => mb_substr($answer['answer_text'] ?? $parser->plain($answer['answer_json'] ?? ['type' => 'doc']), 0, 200),
                'fraction' => $answer['fraction'] ?? null,
            ], $payload['answers'] ?? []);

        return [
            ...$item->only(['id', 'source_order', 'version', 'status', 'question_id', 'answer_key_status', 'warnings']),
            'errors' => (object) $item->errors,
            'name' => (string) ($payload['name'] ?? ''),
            'question_type' => $type,
            'evidence' => mb_substr((string) ($item->raw_content['text'] ?? ''), 0, 1600),
            'prompt' => mb_substr($parser->plain($payload['content_json']), 0, 500),
            'feedback' => mb_substr($parser->plain($payload['general_feedback_json'] ?? ['type' => 'doc']), 0, 500),
            'answers' => $answers,
        ];
    }

    /** @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function initialPayload(array $payload, QuestionType $type): array
    {
        $answers = $payload['answers'] ?? [];
        $config = $payload['config'] ?? [];
        $requiredCount = match ($type) {
            QuestionType::MultipleChoiceMultiple, QuestionType::MultipleChoiceSingle, QuestionType::TrueFalse => 2,
            QuestionType::ShortAnswer => 1,
            QuestionType::Essay => 0,
        };

        if ($type === QuestionType::TrueFalse && ! array_key_exists('correct_answer', $config)) {
            $config['correct_answer'] = null;
        }

        if ($type === QuestionType::Essay) {
            $answers = [];
        }

        $answers = array_pad($answers, $requiredCount, []);
        $payload['answers'] = array_map(fn (array $answer): array => [
            'answer_json' => $answer['answer_json'] ?? null,
            'answer_text' => $answer['answer_text'] ?? '',
            'feedback_json' => $answer['feedback_json'] ?? null,
            'fraction' => (string) ($answer['fraction'] ?? ($type === QuestionType::ShortAnswer ? '100' : '')),
        ], $answers);
        $payload['question_type'] = $type->value;
        $payload['config'] = (object) $config;

        return $payload;
    }
}
