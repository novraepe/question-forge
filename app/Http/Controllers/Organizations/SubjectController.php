<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\AcademicStructure\ListAcademicRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\AcademicIndexRequest;
use App\Http\Requests\Organizations\SaveSubjectRequest;
use App\Models\Organization;
use App\Models\Subject;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SubjectController extends Controller
{
    public function index(AcademicIndexRequest $request, Organization $organization, ListAcademicRecords $records): Response
    {
        $filters = $request->filters();

        return Inertia::render('organizations/academic', [
            'kind' => 'subjects',
            'filters' => $filters,
            'records' => $records->paginate(
                $organization->subjects()->getQuery()->select(['id', 'name', 'code', 'description', 'is_active']),
                $filters['search'],
                $filters['status'],
            ),
        ]);
    }

    public function store(SaveSubjectRequest $request, Organization $organization): RedirectResponse
    {
        $organization->subjects()->create($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mata pelajaran ditambahkan.']);

        return to_route('organizations.subjects.index', $organization);
    }

    public function update(SaveSubjectRequest $request, Organization $organization, Subject $subject): RedirectResponse
    {
        $subject->update($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mata pelajaran diperbarui.']);

        return to_route('organizations.subjects.index', $organization);
    }

    public function destroy(Organization $organization, Subject $subject): RedirectResponse
    {
        $subject->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Mata pelajaran dihapus.']);

        return to_route('organizations.subjects.index', $organization);
    }
}
