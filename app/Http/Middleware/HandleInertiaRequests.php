<?php

namespace App\Http\Middleware;

use App\Models\Permission;
use App\Support\PortalContext;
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
        $portal = PortalContext::resolve($request);

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => fn () => [
                'user' => $request->user(),
                'permissions' => $this->resolveCompanyPermissions($request),
            ],
            'portal' => $portal['portal'],
            'company' => $portal['company'],
            'workshop' => $portal['workshop'],
            'impersonation' => fn () => $request->session()->has('impersonating_company_id')
                ? [
                    'active' => true,
                    'companyId' => $request->session()->get('impersonating_company_id'),
                    'companyName' => $request->session()->get('impersonating_company_name'),
                    'exitUrl' => route('admin.impersonate.exit'),
                ]
                : null,
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
 * @return list<string>
 */
    protected function resolveCompanyPermissions(Request $request): array
    {
        $user = $request->user();

        if (! $user) {
            return [];
        }

        if ((bool) $user->is_root_user) {
            return Permission::query()
                ->where('status', 1)
                ->pluck('slug')
                ->all();
        }

        $company = $request->attributes->get('company');

        if (! $company) {
            return [];
        }

        return $user->permissionsForCompany($company);
    }
}
