<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\OrganizationUpdateRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
            'requiresReview' => $organization->requiresQuestionReview(),
            'counts' => [
                'academicYears' => $organization->academic_years_count,
                'subjects' => $organization->subjects_count,
                'categories' => $organization->categories_count,
            ],
        ]);
    }

    public function update(OrganizationUpdateRequest $request, Organization $organization): RedirectResponse
    {
        DB::transaction(function () use ($request, $organization): void {
            $scope = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            Gate::authorize('manage', $scope);
            $scope->name = $request->string('name')->toString();

            if ($request->has('review_required')) {
                $scope->settings = [...($scope->settings ?? []), 'review_required' => $request->boolean('review_required')];
            }

            $scope->save();
        }, attempts: 3);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Organisasi diperbarui.']);

        return to_route('organizations.show', $organization);
    }
}
