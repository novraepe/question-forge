<?php

namespace App\Http\Requests\Organizations;

use App\Models\Organization;
use App\Models\OrganizationRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MoodleQuizSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage', $this->route('organization'));
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $organization = $this->route('organization');
        abort_unless($organization instanceof Organization, 404);

        return [
            'enabled' => ['required', 'boolean'],
            'base_url' => ['bail', 'required_if:enabled,true', 'nullable', 'string', 'max:255', 'url:http,https',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $parts = parse_url($value);
                    if ($parts === false || array_intersect(['user', 'pass', 'query', 'fragment'], array_keys($parts)) !== []) {
                        $fail('Masukkan alamat utama situs Moodle.');
                    }
                }],
            'courses' => ['present', 'array', 'list'],
            'courses.*' => ['required', 'array:id,name,teacher_ids'],
            'courses.*.id' => ['required', 'integer', 'between:1,2147483647', 'distinct'],
            'courses.*.name' => ['required', 'string', 'max:255'],
            'courses.*.teacher_ids' => ['present', 'array', 'list'],
            'courses.*.teacher_ids.*' => ['required', 'ulid',
                Rule::exists('organization_users', 'id')->where('organization_id', $organization->id)
                    ->where('role', OrganizationRole::Teacher->value)],
        ];
    }
}
