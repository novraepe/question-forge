<?php

use App\Actions\Ai\AiSettings;
use App\Http\Controllers\Settings\AiConnectionController;
use App\Http\Controllers\Settings\AiSettingsController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');

    Route::prefix('settings/ai')->name('ai-settings.')->middleware('can:manage-ai-settings')->group(function (): void {
        Route::get('/', [AiSettingsController::class, 'edit'])->name('edit');
        Route::prefix('connections')->name('connections.')->group(function (): void {
            Route::post('/', [AiConnectionController::class, 'store'])->name('store');
            Route::patch('default', [AiConnectionController::class, 'setDefault'])->name('default');
            Route::patch('{connection}', [AiConnectionController::class, 'update'])->whereUlid('connection')->name('update');
            Route::post('discover', [AiConnectionController::class, 'discover'])->middleware('throttle:10,1')->name('discover');
            Route::post('probe', [AiConnectionController::class, 'probe'])->middleware('throttle:10,1')->name('probe');
        });
        Route::patch('{section}', [AiSettingsController::class, 'update'])
            ->whereIn('section', [AiSettings::Assistant, AiSettings::DocumentImport])->name('update');
        Route::delete('{section}', [AiSettingsController::class, 'reset'])
            ->whereIn('section', [AiSettings::Assistant, AiSettings::DocumentImport])->name('reset');
    });
});
