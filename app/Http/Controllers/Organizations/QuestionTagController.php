<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\ManageQuestionTagsRequest;
use App\Models\Organization;
use App\Models\QuestionTag;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class QuestionTagController extends Controller
{
    public function index(Organization $organization): Response
    {
        return Inertia::render('organizations/questions/tags', [
            'tags' => $organization->tags()->orderBy('name')->orderBy('id')->paginate(20, ['id', 'name']),
        ]);
    }

    public function store(ManageQuestionTagsRequest $request, Organization $organization): RedirectResponse
    {
        return $this->saveTag($request, $organization);
    }

    public function update(ManageQuestionTagsRequest $request, Organization $organization, QuestionTag $tag): RedirectResponse
    {
        return $this->saveTag($request, $organization, $tag);
    }

    public function destroy(Organization $organization, QuestionTag $tag): RedirectResponse
    {
        DB::transaction(function () use ($organization, $tag): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('manage', $scope);
            $record = $scope->tags()->findOrFail($tag->id);

            if ($record->questions()->exists()) {
                throw ValidationException::withMessages(['tag' => 'Lepas tag dari soal yang menggunakannya terlebih dahulu.']);
            }

            $record->delete();
        }, attempts: 3);

        return back();
    }

    private function saveTag(ManageQuestionTagsRequest $request, Organization $organization, ?QuestionTag $tag = null): RedirectResponse
    {
        $name = $request->string('name')->toString();
        $slug = Str::substr(Str::slug($name), 0, 150);

        DB::transaction(function () use ($organization, $tag, $name, $slug): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('manage', $scope);
            $duplicate = $scope->tags()->where('slug', $slug);

            if ($tag !== null) {
                $duplicate->whereKeyNot($tag->id);
            }

            if ($slug === '' || $duplicate->exists()) {
                throw ValidationException::withMessages(['name' => 'Gunakan nama tag yang berbeda dan memuat huruf atau angka.']);
            }

            if ($tag === null) {
                $scope->tags()->create(['name' => $name, 'slug' => $slug]);
            } else {
                $scope->tags()->findOrFail($tag->id)->update(['name' => $name, 'slug' => $slug]);
            }
        }, attempts: 3);

        return back();
    }
}
