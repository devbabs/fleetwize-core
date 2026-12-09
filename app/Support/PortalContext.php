<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\Workshop;
use Illuminate\Http\Request;

/**
 * Which portal the current user belongs to, derived from the request host
 * + the user's own roles — independent of which tenant middleware (if any)
 * actually ran for this specific route. EnsureCompanyTenant/EnsureWorkshopTenant
 * only populate their request attributes on routes gated by that exact
 * middleware, so portal-agnostic routes (like /settings/*) can't rely on
 * those attributes to know which sidebar the user came from. This gives
 * every page — gated or not — the same answer.
 */
class PortalContext
{
    /**
     * @return array{portal: string|null, company: Company|null, workshop: Workshop|null}
     */
    public static function resolve(Request $request): array
    {
        $none = ['portal' => null, 'company' => null, 'workshop' => null];

        $user = $request->user();

        if (! $user) {
            return $none;
        }

        if (self::isCompanySubdomain($request)) {
            $host = $request->getHost();
            $companySlug = explode('.', $host)[0];
            $company = Company::query()->where('slug', $companySlug)->first();

            if (! $company) {
                return $none;
            }

            $companyUser = CompanyUser::query()
                ->where('user_id', $user->id)
                ->where('company_id', $company->id)
                ->first();

            if ($companyUser && $companyUser->role === 'workshop-admin' && $user->workshop) {
                return ['portal' => 'workshop', 'company' => $company, 'workshop' => $user->workshop];
            }

            if (CompanyMembership::canAccessCompanyPortal($user, $company)) {
                return ['portal' => 'company', 'company' => $company, 'workshop' => null];
            }

            return $none;
        }

        if ($user->admin) {
            return ['portal' => 'admin', 'company' => null, 'workshop' => null];
        }

        if ($user->agent) {
            return ['portal' => 'agent', 'company' => null, 'workshop' => null];
        }

        return $none;
    }

    public static function isCompanySubdomain(Request $request): bool
    {
        $host = $request->getHost();
        $tenantDomain = config('fleetwize.tenant_domain');

        return $host !== $tenantDomain
            && $host !== config('fleetwize.app_host')
            && str_ends_with($host, ".{$tenantDomain}");
    }
}
