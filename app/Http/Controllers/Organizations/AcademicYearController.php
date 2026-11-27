<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\AcademicStructure\ListAcademicRecords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\AcademicIndexRequest;
use App\Http\Requests\Organizations\SaveAcademicYearRequest;
use App\Models\AcademicYear;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class AcademicYearController extends Controller
{
    public function index(AcademicIndexRequest $request, Organization $organization, ListAcademicRecords $records): Response
    {
        $filters = $request->filters();

        return Inertia::render('organizations/academic', [
            'kind' => 'academicYears',
            'filters' => $filters,
            'records' => $records->paginate(
                $organization->academicYears()->getQuery()->select(['id', 'name', 'starts_on', 'ends_on', 'is_active']),
                $filters['search'],
                $filters['status'],
            ),
        ]);
    }

    public function store(SaveAcademicYearRequest $request, Organization $organization): RedirectResponse
    {
        $organization->academicYears()->create($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tahun akademik ditambahkan.']);

        return to_route('organizations.academic-years.index', $organization);
    }

    public function update(SaveAcademicYearRequest $request, Organization $organization, AcademicYear $academicYear): RedirectResponse
    {
        $academicYear->update($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tahun akademik diperbarui.']);

        return to_route('organizations.academic-years.index', $organization);
    }

    public function destroy(Organization $organization, AcademicYear $academicYear): RedirectResponse
    {
        $academicYear->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tahun akademik dihapus.']);

        return to_route('organizations.academic-years.index', $organization);
    }
}
