<?php

namespace App\Http\Controllers\Organizations;

use App\Actions\Organizations\ManageOrganizationMembers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationMemberAccountRequest;
use App\Http\Requests\Organizations\StoreOrganizationMemberRequest;
use App\Http\Requests\Organizations\UpdateOrganizationMemberRequest;
use App\Models\Organization;
use App\Models\OrganizationRole;
use App\Models\OrganizationUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationMemberController extends Controller
{
    public function index(Organization $organization): Response
    {
        $memberships = $organization->memberships()
            ->with('user:id,name,email')
            ->orderBy('joined_at')
            ->orderBy('id')
            ->paginate(15, ['id', 'user_id', 'role', 'joined_at']);

        return Inertia::render('organizations/members', ['memberships' => $memberships]);
    }

    public function store(StoreOrganizationMemberRequest $request, Organization $organization, ManageOrganizationMembers $members): RedirectResponse
    {
        $members->add(
            $organization,
            $request->string('email')->lower()->toString(),
            OrganizationRole::from($request->string('role')->toString()),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Anggota ditambahkan.']);

        return to_route('organizations.memberships.index', $organization);
    }

    public function storeAccount(StoreOrganizationMemberAccountRequest $request, Organization $organization, ManageOrganizationMembers $members): RedirectResponse
    {
        $members->createAccount(
            $organization,
            $request->string('name')->toString(),
            $request->string('email')->toString(),
            $request->string('password')->toString(),
            OrganizationRole::from($request->string('role')->toString()),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Akun dibuat dan anggota ditambahkan.']);

        return to_route('organizations.memberships.index', $organization);
    }

    public function update(
        UpdateOrganizationMemberRequest $request,
        Organization $organization,
        OrganizationUser $membership,
        ManageOrganizationMembers $members,
    ): RedirectResponse {
        $canManage = $members->changeRole($organization, $membership, OrganizationRole::from($request->string('role')->toString()));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Peran anggota diperbarui.']);

        return to_route($canManage ? 'organizations.memberships.index' : 'organizations.show', $organization);
    }

    public function destroy(Organization $organization, OrganizationUser $membership, ManageOrganizationMembers $members): RedirectResponse
    {
        $canManage = $members->remove($organization, $membership);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Keanggotaan dihapus.']);

        if ($canManage) {
            return to_route('organizations.memberships.index', $organization);
        }

        return Gate::allows('view', $organization) ? to_route('organizations.show', $organization) : to_route('dashboard');
    }
}
