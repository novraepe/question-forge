<?php

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\OrganizationRole;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'canManageAiSettings' => fn (): bool => $request->user()?->can('manage-ai-settings') === true,
            'organizationContext' => fn () => $this->organizationContext($request),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /** @return array{id: string, name: string, canManage: bool, canAuthor: bool, canReview: bool}|null */
    private function organizationContext(Request $request): ?array
    {
        $organization = $request->route('organization');
        $user = $request->user();

        if (! $organization instanceof Organization || $user === null) {
            return null;
        }

        $role = $organization->roleOf($user);

        return $role === null ? null : [
            'id' => $organization->id,
            'name' => $organization->name,
            'canManage' => $role === OrganizationRole::Administrator,
            'canReview' => in_array($role, [OrganizationRole::Administrator, OrganizationRole::Reviewer], true),
            'canAuthor' => in_array($role, [OrganizationRole::Administrator, OrganizationRole::Teacher], true),
        ];
    }
}
