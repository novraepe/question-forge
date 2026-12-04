<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Ai\AiConnectionCatalog;
use App\Actions\Ai\AiSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateAiSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AiSettingsController extends Controller
{
    public function edit(AiSettings $settings, AiConnectionCatalog $catalog): Response
    {
        return Inertia::render('settings/ai', [
            'assistant' => $settings->forPage(AiSettings::Assistant),
            'documentImport' => $settings->forPage(AiSettings::DocumentImport),
            'catalog' => $catalog->forPage(),
        ]);
    }

    public function update(UpdateAiSettingsRequest $request, string $section, AiSettings $settings): RedirectResponse
    {
        $settings->save($section, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan AI disimpan.']);

        return to_route('ai-settings.edit');
    }

    public function reset(Request $request, string $section, AiSettings $settings): RedirectResponse
    {
        $settings->reset($section, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Konfigurasi server digunakan kembali.']);

        return to_route('ai-settings.edit');
    }
}
