<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\AcademicStructure\ListAcademicRecords;
use App\Actions\AcademicStructure\ManageQuestionCategories;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\AcademicIndexRequest;
use App\Http\Requests\Organizations\SaveQuestionCategoryRequest;
use App\Models\Organization;
use App\Models\QuestionCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class QuestionCategoryController extends Controller
{
    public function index(AcademicIndexRequest $request, Organization $organization, ListAcademicRecords $records): Response
    {
        $filters = $request->filters();

        return Inertia::render('organizations/academic', [
            'kind' => 'categories',
            'filters' => $filters,
            'records' => $records->paginate(
                $organization->categories()->getQuery()
                    ->select(['id', 'parent_id', 'name', 'description', 'sort_order', 'is_active'])
                    ->with('parent:id,name')
                    ->orderBy('sort_order'),
                $filters['search'],
                $filters['status'],
            ),
            'parents' => fn () => Gate::allows('manage', $organization)
                ? $organization->categories()->orderBy('name')->orderBy('id')->get(['id', 'parent_id', 'name'])
                : [],
        ]);
    }

    public function store(SaveQuestionCategoryRequest $request, Organization $organization, ManageQuestionCategories $categories): RedirectResponse
    {
        $categories->save($organization, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori ditambahkan.']);

        return to_route('organizations.categories.index', $organization);
    }

    public function update(
        SaveQuestionCategoryRequest $request,
        Organization $organization,
        QuestionCategory $category,
        ManageQuestionCategories $categories,
    ): RedirectResponse {
        $categories->save($organization, $request->user(), $request->validated(), $category);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori diperbarui.']);

        return to_route('organizations.categories.index', $organization);
    }

    public function destroy(Organization $organization, QuestionCategory $category, ManageQuestionCategories $categories): RedirectResponse
    {
        $categories->delete($organization, $category);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kategori dihapus.']);

        return to_route('organizations.categories.index', $organization);
    }
}
