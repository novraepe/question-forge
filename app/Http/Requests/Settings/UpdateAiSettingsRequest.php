<?php

namespace App\Http\Requests\Settings;

use App\Actions\Ai\AiSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAiSettingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $common = [
            'model' => ['required', 'string', 'max:255'],
            'api_key' => ['nullable', 'string', 'max:4096', 'regex:/\A[^\r\n]+\z/'],
        ];

        if ($this->route('section') === AiSettings::DocumentImport) {
            return [...$common, 'url' => ['required', 'url:https', 'max:2048']];
        }

        return [
            ...$common,
            'provider' => ['required', Rule::in(AiSettings::Providers)],
            'base_url' => ['exclude_unless:provider,openai_compatible', 'required', 'url:https,http', 'max:2048'],
            'daily_organization_jobs' => ['required', 'integer', 'between:0,2147483647'],
            'daily_user_jobs' => ['required', 'integer', 'between:0,2147483647'],
            'retention_days' => ['required', 'integer', 'between:1,36500'],
        ];
    }
}
