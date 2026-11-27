<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\OrganizationUpdateRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController extends Controller
{
    public function index(Request $request): Response
    {
        $organizations = Organization::query()
            ->where('status', 'active')
            ->whereHas('memberships', fn ($memberships) => $memberships->where('user_id', $request->user()->id))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15, ['id', 'name']);

        return Inertia::render('dashboard', ['organizations' => $organizations]);
    }

    public function show(Organization $organization): Response
    {
        $organization->loadCount(['academicYears', 'subjects', 'categories']);

        return Inertia::render('organizations/show', [
            'counts' => [
                'academicYears' => $organization->academic_years_count,
                'subjects' => $organization->subjects_count,
                'categories' => $organization->categories_count,
            ],
        ]);
    }

    public function update(OrganizationUpdateRequest $request, Organization $organization): RedirectResponse
    {
        $organization->update($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Organisasi diperbarui.']);

        return to_route('organizations.show', $organization);
    }
}
