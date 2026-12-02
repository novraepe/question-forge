<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\MoodleExport\ManageMoodleExports;
use App\Actions\MoodleExport\MoodleQuizSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreExportJobRequest;
use App\Http\Requests\Organizations\StoreMoodleQuizPackageRequest;
use App\Models\ExportJob;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportJobController extends Controller
{
    public function index(Request $request, Organization $organization): Response
    {
        Gate::authorize('create', [ExportJob::class, $organization]);

        return Inertia::render('organizations/exports/index', [
            'exports' => $organization->exportJobs()->where('requested_by', $request->user()->id)
                ->latest()->orderByDesc('id')->paginate(15, ['id', 'format', 'mode', 'status', 'question_count', 'created_at', 'expires_at'])
                ->through(fn (ExportJob $job): array => [...$job->toArray(), 'status' => $this->status($job)]),
            'categories' => $organization->categories()->orderBy('name')->orderBy('id')->get(['id', 'name', 'parent_id']),
            'maxQuestions' => ManageMoodleExports::MaxQuestions,
        ]);
    }

    public function store(StoreExportJobRequest $request, Organization $organization, ManageMoodleExports $exports): RedirectResponse
    {
        $job = $exports->start($organization, $request->user(), $request->validated());

        return to_route('organizations.exports.show', [$organization, $job]);
    }

    public function show(Organization $organization, ExportJob $exportJob): Response
    {
        Gate::authorize('view', $exportJob);

        return Inertia::render('organizations/exports/show', [
            'job' => [
                ...$exportJob->only(['id', 'format', 'mode', 'question_count', 'file_size', 'created_at', 'expires_at', 'exporter_version', 'warnings', 'errors']),
                'quiz' => $exportJob->quiz_settings,
                'status' => $this->status($exportJob),
            ],
        ]);
    }

    public function storePackage(StoreMoodleQuizPackageRequest $request, Organization $organization, ManageMoodleExports $exports): RedirectResponse
    {
        $job = $exports->start($organization, $request->user(), [...$request->validated(), 'format' => 'moodle_mbz', 'mode' => 'selection']);

        return to_route('organizations.exports.show', [$organization, $job]);
    }

    public function download(Request $request, Organization $organization, ExportJob $exportJob, ManageMoodleExports $exports, MoodleQuizSettings $moodle): StreamedResponse
    {
        Gate::authorize('view', $exportJob);
        abort_unless(in_array($this->status($exportJob), ['completed', 'completed_with_warnings'], true) && $exportJob->file_path !== null, 404);
        abort_if($exportJob->isQuizPackage() && ! $moodle->canUsePackage($exportJob, $request->user()), 404);
        $ids = array_column($exportJob->selection, 'id');
        abort_unless($ids !== [] && $exports->visibleQuestions($organization, $request->user())->whereKey($ids)->count() === count($ids), 404);

        $stream = Storage::disk($exportJob->disk)->readStream($exportJob->file_path);
        abort_unless(is_resource($stream), 404);

        $extension = $exportJob->isQuizPackage() ? 'mbz' : 'xml';

        return response()->streamDownload(function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, "questionforge-{$exportJob->id}.{$extension}", [
            'Content-Type' => $exportJob->isQuizPackage() ? 'application/octet-stream' : 'application/xml; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function status(ExportJob $job): string
    {
        return $job->expires_at?->lessThanOrEqualTo(now()) === true ? 'expired' : $job->status;
    }
}
