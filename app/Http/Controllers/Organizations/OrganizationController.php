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
            'allowsImportAi' => $organization->allowsImportAi(),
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

            $settings = $scope->settings ?? [];

            foreach (['review_required', 'allow_import_ai'] as $setting) {
                if ($request->has($setting)) {
                    $settings[$setting] = $request->boolean($setting);
                }
            }

            $scope->settings = $settings ?: $scope->settings;
            $scope->save();
        }, attempts: 3);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Organisasi diperbarui.']);

        return to_route('organizations.show', $organization);
    }
}
