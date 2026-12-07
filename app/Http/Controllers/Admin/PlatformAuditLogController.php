<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\SystemLog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlatformAuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        $companyId = $request->input('company_id');
        $category = $request->input('category');
        $search = trim((string) $request->input('search', ''));

        $logs = SystemLog::query()
            ->with(['user:id,first_name,last_name,email', 'company:id,name,slug'])
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when($category, fn ($q) => $q->where('category', $category))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('event', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (SystemLog $log) => [
                'id' => $log->id,
                'event' => $log->event,
                'category' => $log->category,
                'severity' => $log->severity,
                'description' => $log->description,
                'companyName' => $log->company?->name ?? 'Platform',
                'actor' => $log->user?->email ?? 'System',
                'ipAddress' => $log->ip_address,
                'metadata' => $log->metadata,
                'createdAt' => $log->created_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/audit-logs/index', [
            'logs' => $logs,
            'companies' => Company::query()->select('id', 'name')->orderBy('name')->get(),
            'filters' => [
                'company_id' => $companyId,
                'category' => $category,
                'search' => $search,
            ],
        ]);
    }
}