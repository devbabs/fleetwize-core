<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class CompanyImpersonationController extends Controller
{
    public function store(Request $request, Company $company, SystemLogService $systemLog): Response
    {
        $admin = $request->user();
        abort_unless($admin && $admin->is_admin, 403);

        $request->session()->put([
            'impersonating_company_id' => $company->id,
            'impersonating_company_name' => $company->name,
        ]);

        $systemLog->log(
            event: 'admin.company_impersonated',
            description: "Admin {$admin->email} entered company portal for {$company->name} ({$company->slug}).",
            subject: $company,
            metadata: [
                'admin_id' => $admin->id,
                'admin_email' => $admin->email,
                'target_company_id' => $company->id,
                'target_company_slug' => $company->slug,
            ],
            company: $company,
            request: $request,
            category: 'admin',
            severity: 'warning',
        );

        $scheme = $request->getScheme();
        $baseDomain = config('app.tenant_domain', 'fleetwize.io');
        $targetUrl = "{$scheme}://{$company->slug}.{$baseDomain}/overview";

        return Inertia::location($targetUrl);
    }

    public function destroy(Request $request, SystemLogService $systemLog): Response
    {
        $admin = $request->user();
        $companyId = $request->session()->pull('impersonating_company_id');
        $companyName = $request->session()->pull('impersonating_company_name');

        if ($admin && $companyId) {
            $company = Company::find($companyId);

            $systemLog->log(
                event: 'admin.company_impersonation_ended',
                description: "Admin {$admin->email} exited company portal for {$companyName}.",
                subject: $company,
                metadata: [
                    'admin_id' => $admin->id,
                    'target_company_id' => $companyId,
                ],
                company: $company,
                request: $request,
                category: 'admin',
                severity: 'info',
            );

            $redirectUrl = $company
                ? route('admin.companies.show', $company)
                : route('admin.companies.index');

            return Inertia::location($redirectUrl);
        }

        return Inertia::location(route('admin.companies.index'));
    }
}