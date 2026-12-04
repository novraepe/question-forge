<?php

use App\Http\Controllers\Organizations\AcademicYearController;
use App\Http\Controllers\Organizations\AiCandidateController;
use App\Http\Controllers\Organizations\AiJobController;
use App\Http\Controllers\Organizations\DocumentImportController;
use App\Http\Controllers\Organizations\ExportJobController;
use App\Http\Controllers\Organizations\MoodleQuizSettingsController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\OrganizationMemberController;
use App\Http\Controllers\Organizations\QuestionBankController;
use App\Http\Controllers\Organizations\QuestionCategoryController;
use App\Http\Controllers\Organizations\QuestionController;
use App\Http\Controllers\Organizations\QuestionMediaController;
use App\Http\Controllers\Organizations\QuestionReviewController;
use App\Http\Controllers\Organizations\QuestionTagController;
use App\Http\Controllers\Organizations\SubjectController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [OrganizationController::class, 'index'])->name('dashboard');
    Route::get('organizations', [OrganizationController::class, 'index'])->name('organizations.index');

    Route::prefix('organizations/{organization}')
        ->name('organizations.')
        ->scopeBindings()
        ->middleware('can:view,organization')
        ->group(function (): void {
            Route::get('/', [OrganizationController::class, 'show'])->name('show');
            Route::patch('/', [OrganizationController::class, 'update'])->name('update')->can('manage', 'organization');

            Route::apiResource('members', OrganizationMemberController::class)
                ->parameters(['members' => 'membership'])
                ->names('memberships')
                ->except('show')
                ->middleware('can:manage,organization');
            Route::post('members/accounts', [OrganizationMemberController::class, 'storeAccount'])
                ->name('memberships.store-account')
                ->can('manage', 'organization');

            Route::prefix('imports')->name('imports.')->group(function (): void {
                Route::get('/', [DocumentImportController::class, 'index'])->name('index');
                Route::post('/', [DocumentImportController::class, 'store'])->name('store')->middleware('throttle:10,1');
                Route::get('template/{format}', [DocumentImportController::class, 'template'])->whereIn('format', ['rtf', 'docx'])->name('template');
                Route::get('{import}', [DocumentImportController::class, 'show'])->name('show');
                Route::get('{import}/images/{asset}', [DocumentImportController::class, 'image'])->whereUlid('asset')->name('image');
                Route::post('{import}/confirm', [DocumentImportController::class, 'confirm'])->name('confirm');
                Route::post('{import}/retry', [DocumentImportController::class, 'retry'])->name('retry');
                Route::post('{import}/cancel', [DocumentImportController::class, 'cancel'])->name('cancel');
                Route::get('{import}/items/{item}/edit', [DocumentImportController::class, 'edit'])->name('items.edit');
                Route::patch('{import}/items/{item}', [DocumentImportController::class, 'update'])->name('items.update');
                Route::post('{import}/items/{item}/preview', [DocumentImportController::class, 'preview'])->name('items.preview');
                Route::post('{import}/items/{item}/reject', [DocumentImportController::class, 'reject'])->name('items.reject');
            });

            Route::prefix('exports')->name('exports.')->group(function (): void {
                Route::get('/', [ExportJobController::class, 'index'])->name('index');
                Route::post('moodle-xml', [ExportJobController::class, 'store'])->middleware('throttle:12,1')->name('store');
                Route::post('moodle-quiz', [ExportJobController::class, 'storePackage'])->middleware('throttle:12,1')->name('store-package');
                Route::get('moodle-settings', [MoodleQuizSettingsController::class, 'show'])->can('manage', 'organization')->name('moodle-settings.show');
                Route::patch('moodle-settings', [MoodleQuizSettingsController::class, 'update'])->can('manage', 'organization')->name('moodle-settings.update');
                Route::get('{exportJob}', [ExportJobController::class, 'show'])->name('show');
                Route::get('{exportJob}/download', [ExportJobController::class, 'download'])->name('download');
            });

            Route::prefix('ai')->name('ai.')->group(function (): void {
                Route::get('/', [AiJobController::class, 'index'])->name('index');
                Route::post('/references/preview', [AiJobController::class, 'previewReference'])
                    ->middleware('throttle:15,1')->name('references.preview');
                Route::post('/jobs', [AiJobController::class, 'store'])->middleware('throttle:12,1')->name('store');
                Route::post('/jobs/{aiJob}/duplicate', [AiJobController::class, 'duplicate'])->middleware('throttle:12,1')->name('duplicate');
                Route::get('/jobs/{aiJob}', [AiJobController::class, 'show'])->name('show');
                Route::get('/jobs/{aiJob}/download-rtf', [AiJobController::class, 'downloadRtf'])->name('download-rtf');
                Route::get('/jobs/{aiJob}/download-template/{format}', [AiJobController::class, 'downloadTemplate'])
                    ->whereIn('format', ['docx', 'rtf'])->name('download-template');
                Route::post('/jobs/{aiJob}/cancel', [AiJobController::class, 'cancel'])->name('cancel');
                Route::post('/jobs/{aiJob}/retry', [AiJobController::class, 'retry'])->name('retry');
                Route::post('/jobs/{aiJob}/candidates/bulk-draft', [AiCandidateController::class, 'bulkDraft'])->name('candidates.bulk-draft');
                Route::get('/jobs/{aiJob}/candidates/{candidate}/edit', [AiCandidateController::class, 'edit'])->whereNumber('candidate')->name('candidates.edit');
                Route::post('/jobs/{aiJob}/candidates/{candidate}/preview', [AiCandidateController::class, 'preview'])->whereNumber('candidate')->name('candidates.preview');
                Route::post('/jobs/{aiJob}/candidates/{candidate}', [AiCandidateController::class, 'store'])->whereNumber('candidate')->name('candidates.store');
            });

            Route::get('questions', [QuestionBankController::class, 'index'])->name('questions.index');
            Route::get('questions/create', [QuestionController::class, 'create'])->name('questions.create');
            Route::post('questions', [QuestionController::class, 'store'])->name('questions.store');
            Route::post('questions/preview', [QuestionController::class, 'preview'])->name('questions.preview');
            Route::get('questions/{question}/edit', [QuestionController::class, 'edit'])->name('questions.edit');
            Route::patch('questions/{question}', [QuestionController::class, 'update'])->name('questions.update');
            Route::post('questions/{question}/preview', [QuestionController::class, 'preview'])->name('questions.preview-edit');

            Route::get('reviews', [QuestionBankController::class, 'index'])->name('reviews.index');
            Route::post('questions/bulk-actions', [QuestionBankController::class, 'action'])->name('questions.bulk');
            Route::get('questions/{question}', [QuestionBankController::class, 'show'])->name('questions.show');
            Route::patch('questions/{question}/bank', [QuestionBankController::class, 'action'])->name('questions.action');
            Route::post('questions/{question}/duplicate', [QuestionBankController::class, 'duplicate'])->name('questions.duplicate');
            Route::get('questions/{question}/revisions/{revision}', [QuestionBankController::class, 'revision'])->name('questions.revision');
            Route::post('questions/{question}/restore/{revision}', [QuestionBankController::class, 'restore'])->name('questions.restore');
            Route::post('questions/{question}/review', [QuestionReviewController::class, 'store'])->name('questions.review');
            Route::apiResource('tags', QuestionTagController::class)->except('show')->middleware('can:manage,organization');

            Route::post('question-media', [QuestionMediaController::class, 'store'])->name('question-media.store')->middleware('throttle:30,1');
            Route::get('question-media/{questionMedia}', [QuestionMediaController::class, 'show'])->name('question-media.show');

            Route::apiResource('academic-years', AcademicYearController::class)
                ->except('show')
                ->middlewareFor(['store', 'update', 'destroy'], 'can:manage,organization');

            Route::apiResource('subjects', SubjectController::class)
                ->except('show')
                ->middlewareFor(['store', 'update', 'destroy'], 'can:manage,organization');

            Route::apiResource('categories', QuestionCategoryController::class)
                ->except('show')
                ->middlewareFor(['store', 'update', 'destroy'], 'can:manage,organization');
        });
});

require __DIR__.'/settings.php';
