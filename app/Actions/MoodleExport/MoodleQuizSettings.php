<?php

namespace App\Actions\MoodleExport;

use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\User;

class MoodleQuizSettings
{
    /** @return array{enabled: bool, base_url: string, courses: list<array{id: int, name: string, teacher_ids: list<string>}>} */
    public function settings(Organization $organization): array
    {
        $settings = $organization->settings['moodle_quiz'] ?? [];

        return [
            'enabled' => ($settings['enabled'] ?? false) === true,
            'base_url' => (string) ($settings['base_url'] ?? ''),
            'courses' => array_values(array_map(fn (array $course): array => [
                'id' => (int) $course['id'],
                'name' => (string) $course['name'],
                'teacher_ids' => array_values(array_map(strval(...), $course['teacher_ids'])),
            ], $settings['courses'] ?? [])),
        ];
    }

    /** @return list<array{id: int, name: string}> */
    public function courses(Organization $organization, User $user): array
    {
        $settings = $this->settings($organization);
        if (! config('moodle-export.quiz_packages') || ! $settings['enabled'] || $settings['base_url'] === '') {
            return [];
        }

        $membership = $organization->memberships()->whereBelongsTo($user)->first();
        if ($organization->status !== 'active' || $membership === null) {
            return [];
        }

        $courses = [];
        foreach ($settings['courses'] as $course) {
            if ($membership->role === OrganizationRole::Administrator
                || ($membership->role === OrganizationRole::Teacher && in_array($membership->id, $course['teacher_ids'], true))) {
                $courses[] = ['id' => $course['id'], 'name' => $course['name']];
            }
        }

        return $courses;
    }

    public function canUsePackage(ExportJob $job, User $user): bool
    {
        $settings = $job->quiz_settings;

        return $settings !== null
            && $this->settings($job->organization)['base_url'] === $settings['base_url']
            && collect($this->courses($job->organization, $user))->contains('id', $settings['course_id']);
    }
}
