<?php

namespace App\Actions\AcademicStructure;

use App\Models\Organization;
use App\Models\QuestionCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ManageQuestionCategories
{
    /** @param array<string, mixed> $attributes */
    public function save(Organization $organization, User $actor, array $attributes, ?QuestionCategory $category = null): void
    {
        DB::transaction(function () use ($organization, $actor, $attributes, $category): void {
            $lockedOrganization = $this->lockForManagement($organization);
            $record = $category === null
                ? $lockedOrganization->categories()->make(['sort_order' => 0])
                : $lockedOrganization->categories()->findOrFail($category->id);

            $parentId = $attributes['parent_id'] ?? null;
            $ancestors = [];

            while (is_string($parentId)) {
                $parent = $lockedOrganization->categories()->find($parentId);

                if ($parent === null) {
                    throw ValidationException::withMessages(['parent_id' => 'Kategori induk harus berasal dari organisasi ini.']);
                }

                if ($parent->id === $record->id || isset($ancestors[$parent->id])) {
                    throw ValidationException::withMessages(['parent_id' => 'Kategori induk akan membentuk siklus.']);
                }

                $ancestors[$parent->id] = true;
                $parentId = $parent->parent_id;
            }

            $record->fill($attributes);

            if (! $record->exists) {
                $record->created_by = $actor->id;
            }

            $record->save();
        });
    }

    public function delete(Organization $organization, QuestionCategory $category): void
    {
        DB::transaction(function () use ($organization, $category): void {
            $lockedOrganization = $this->lockForManagement($organization);
            $record = $lockedOrganization->categories()->findOrFail($category->id);

            if ($record->children()->exists()) {
                throw ValidationException::withMessages(['category' => 'Pindahkan atau hapus subkategori terlebih dahulu.']);
            }

            if ($record->questions()->exists()) {
                throw ValidationException::withMessages(['category' => 'Pindahkan soal yang memakai kategori ini terlebih dahulu.']);
            }

            $record->delete();
        });
    }

    private function lockForManagement(Organization $organization): Organization
    {
        $lockedOrganization = Organization::query()->lockForUpdate()->findOrFail($organization->id);

        Gate::authorize('manage', $lockedOrganization);

        return $lockedOrganization;
    }
}
