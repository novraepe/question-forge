<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\MoodleExport\MoodleQuizSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\MoodleQuizSettingsRequest;
use App\Models\Organization;
use App\Models\OrganizationRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class MoodleQuizSettingsController extends Controller
{
    public function show(Organization $organization, MoodleQuizSettings $moodle): Response
    {
        $teachers = $organization->memberships()->where('role', OrganizationRole::Teacher->value)
            ->with('user:id,name')->get()->map(fn ($membership): array => [
                'id' => $membership->id, 'name' => $membership->user->name,
            ])->sortBy('name')->values();
        $currentIds = $teachers->pluck('id')->all();
        $settings = $moodle->settings($organization);
        foreach ($settings['courses'] as &$course) {
            $course['teacher_ids'] = array_values(array_intersect($course['teacher_ids'], $currentIds));
        }
        unset($course);

        return Inertia::render('organizations/exports/moodle-settings', [
            'settings' => $settings,
            'builderEnabled' => (bool) config('moodle-export.quiz_packages'),
            'teachers' => $teachers,
        ]);
    }

    public function update(MoodleQuizSettingsRequest $request, Organization $organization): RedirectResponse
    {
        DB::transaction(function () use ($request, $organization): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('manage', $scope);
            $settings = $request->validated();
            $scope->update(['settings' => [
                ...($scope->settings ?? []),
                'moodle_quiz' => [
                    'enabled' => $request->boolean('enabled'),
                    'base_url' => rtrim($settings['base_url'] ?? '', '/'),
                    'courses' => array_map(fn (array $course): array => [
                        'id' => (int) $course['id'], 'name' => $course['name'],
                        'teacher_ids' => array_values(array_unique(array_map(strtolower(...), $course['teacher_ids']))),
                    ], $settings['courses']),
                ],
            ]]);
        }, attempts: 3);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Pengaturan Moodle disimpan.']);

        return to_route('organizations.exports.moodle-settings.show', $organization);
    }
}
