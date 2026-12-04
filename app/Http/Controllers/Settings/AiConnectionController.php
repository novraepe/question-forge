<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Ai\AiConnectionCatalog;
use App\Actions\Ai\Providers\AiProviderDiagnostics;
use App\Actions\Ai\Providers\ProviderFailure;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\AiConnectionRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AiConnectionController extends Controller
{
    public function store(AiConnectionRequest $request, AiConnectionCatalog $catalog): RedirectResponse
    {
        $catalog->save(null, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koneksi AI ditambahkan.']);

        return to_route('ai-settings.edit');
    }

    public function update(AiConnectionRequest $request, string $connection, AiConnectionCatalog $catalog): RedirectResponse
    {
        $catalog->save(strtolower($connection), $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Koneksi dan model AI disimpan.']);

        return to_route('ai-settings.edit');
    }

    public function setDefault(AiConnectionRequest $request, AiConnectionCatalog $catalog): RedirectResponse
    {
        $selection = $request->validated();
        $catalog->setDefault(isset($selection['connection_id'])
            ? ['connection_id' => $selection['connection_id'], 'model' => $selection['model']]
            : null, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Model default disimpan.']);

        return to_route('ai-settings.edit');
    }

    public function discover(AiConnectionRequest $request, AiConnectionCatalog $catalog, AiProviderDiagnostics $diagnostics): JsonResponse
    {
        $input = $request->validated();
        $configuration = $catalog->draft($input, $input['connection_id'] ?? null);
        try {
            return $this->result(['ok' => true, ...$diagnostics->discover($configuration, $input['cursor'] ?? null)]);
        } catch (ProviderFailure $error) {
            return $this->result(['ok' => false, 'code' => $error->reason, 'message' => $error->getMessage()]);
        }
    }

    public function probe(AiConnectionRequest $request, AiConnectionCatalog $catalog, AiProviderDiagnostics $diagnostics): JsonResponse
    {
        $input = $request->validated();
        $configuration = $catalog->draft($input, $input['connection_id'] ?? null);
        try {
            return $this->result(['ok' => true, 'latency_ms' => $diagnostics->probe($configuration, $input['model'])]);
        } catch (ProviderFailure $error) {
            return $this->result(['ok' => false, 'code' => $error->reason, 'message' => $error->getMessage()]);
        }
    }

    /** @param array<string, mixed> $data */
    private function result(array $data): JsonResponse
    {
        return response()->json($data, headers: ['Cache-Control' => 'no-store, private']);
    }
}
