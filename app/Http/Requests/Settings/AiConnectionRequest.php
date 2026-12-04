<?php

namespace App\Http\Requests\Settings;

use App\Actions\Ai\AiSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AiConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-ai-settings') === true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $model = ['string', 'max:255', 'regex:/\A[^\s\p{Cc}]+\z/u'];
        $connectionId = ['nullable', 'string', 'regex:/\A(?:legacy|[0-7][0-9a-hjkmnp-tv-z]{25})\z/'];
        if ($this->routeIs('ai-settings.connections.default')) {
            return [
                'connection_id' => ['required_with:model', ...$connectionId],
                'model' => ['required_with:connection_id', 'nullable', ...$model],
            ];
        }

        $credentials = [
            'provider' => ['required', Rule::in(AiSettings::Providers)],
            'base_url' => ['exclude_unless:provider,openai_compatible', 'required', 'url:https,http', 'max:2048'],
            'api_key' => ['nullable', 'string', 'max:4096', 'regex:/\A[^\r\n]+\z/'],
        ];
        if ($this->routeIs('ai-settings.connections.discover')) {
            return [...$credentials, 'connection_id' => $connectionId, 'cursor' => ['nullable', 'string', 'max:255']];
        }
        if ($this->routeIs('ai-settings.connections.probe')) {
            return [...$credentials, 'connection_id' => $connectionId, 'model' => ['required', ...$model]];
        }

        return [
            ...$credentials,
            'name' => ['required', 'string', 'max:120'],
            'active' => ['required', 'boolean'],
            'models' => ['sometimes', 'array', 'list'],
            'models.*' => ['required', ...$model, 'distinct:strict'],
        ];
    }
}
