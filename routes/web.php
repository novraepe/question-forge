<?php

use App\Http\Controllers\Organizations\AcademicYearController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\OrganizationMemberController;
use App\Http\Controllers\Organizations\QuestionCategoryController;
use App\Http\Controllers\Organizations\QuestionController;
use App\Http\Controllers\Organizations\QuestionMediaController;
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

            Route::get('questions', [QuestionController::class, 'index'])->name('questions.index');
            Route::get('questions/create', [QuestionController::class, 'create'])->name('questions.create');
            Route::post('questions', [QuestionController::class, 'store'])->name('questions.store');
            Route::post('questions/preview', [QuestionController::class, 'preview'])->name('questions.preview');
            Route::get('questions/{question}/edit', [QuestionController::class, 'edit'])->name('questions.edit');
            Route::patch('questions/{question}', [QuestionController::class, 'update'])->name('questions.update');
            Route::post('questions/{question}/preview', [QuestionController::class, 'preview'])->name('questions.preview-edit');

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
