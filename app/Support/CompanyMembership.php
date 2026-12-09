<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;

/**
 * The single place "is this user an admin of this company" is decided —
 * shared by EnsureCompanyTenant (HTTP route gating) and the broadcasting
 * channel authorization in routes/channels.php, which is a structurally
 * separate code path (/broadcasting/auth) that HTTP middleware never runs
 * on. Keeping both checks backed by this one helper stops them silently
 * drifting apart.
 */
class CompanyMembership
{
    public static function isCompanyAdmin(?User $user, Company $company): bool
    {
        if (! $user) {
            return false;
        }

        $companyUser = CompanyUser::query()
            ->where('user_id', $user->id)
            ->where('company_id', $company->id)
            ->first();

        return $companyUser !== null
            && $companyUser->role === 'admin'
            && (int) $companyUser->company_id === (int) $company->id;
    }

    public static function canAccessCompanyPortal(?User $user, Company $company): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->admin && (int) session('impersonating_company_id') === (int) $company->id) {
            return true;
        }

        $belongsToCompany = CompanyUser::query()
            ->where('user_id', $user->id)
            ->where('company_id', $company->id)
            ->exists();

        if (! $belongsToCompany) {
            return false;
        }

        return (bool) $user->is_root_user
            || $user->hasCompanyPermission($company, 'overview.view');
    }
}
