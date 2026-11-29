<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Company\Concerns\ResolvesCompany;
use App\Models\SystemLog;
use App\Services\SystemLogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SystemLogController extends Controller
{
    //
    use ResolvesCompany;

    public function index(Request $request): Response
    {
        $company = $this->currentCompany($request);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'category' => (string) $request->query('category', ''),
            'severity' => (string) $request->query('severity', ''),
            'user_id' => (string) $request->query('user_id', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];

        $logs = $this->filteredQuery($company->id, $filters)
            ->with('user')
            ->latest()
            ->paginate(25)
            ->withQueryString()
            ->through(fn (SystemLog $log) => $this->transformLog($log));

        $categories = SystemLog::query()
            ->where('company_id', $company->id)
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->values();

        $actors = SystemLog::query()
            ->where('company_id', $company->id)
            ->whereNotNull('user_id')
            ->with('user')
            ->select('user_id', 'actor_name')
            ->distinct()
            ->get()
            ->unique('user_id')
            ->map(fn (SystemLog $row) => [
                'id' => $row->user_id,
                'name' => $row->actor_name ?: SystemLogService::resolveActorName($row->user) ?: "User #{$row->user_id}",
            ])
            ->sortBy('name')
            ->values();

        return Inertia::render('company/system-logs/index', [
            'logs' => $logs,
            'filters' => $filters,
            'filterOptions' => [
                'categories' => $categories,
                'severities' => ['info', 'warning', 'critical'],
                'actors' => $actors,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $company = $this->currentCompany($request);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'category' => (string) $request->query('category', ''),
            'severity' => (string) $request->query('severity', ''),
            'user_id' => (string) $request->query('user_id', ''),
            'date_from' => (string) $request->query('date_from', ''),
            'date_to' => (string) $request->query('date_to', ''),
        ];

        $filename = 'audit-trail-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($company, $filters): void {
            $handle = fopen('php://output', 'w');

            fputcsv($handle, [
                'Timestamp',
                'Actor',
                'Role',
                'Category',
                'Event',
                'Severity',
                'Target',
                'Description',
                'Before',
                'After',
                'IP Address',
                'User Agent',
            ]);

            $this->filteredQuery($company->id, $filters)
                ->with('user')
                ->latest()
                ->chunk(200, function ($rows) use ($handle): void {
                    foreach ($rows as $row) {
                        $item = $this->transformLog($row);
                        fputcsv($handle, [
                            $item['createdAt'],
                            $item['actorName'],
                            $item['actorRole'] ?? '',
                            $item['category'],
                            $item['event'],
                            $item['severity'],
                            $item['subjectLabel'] ?? '',
                            $item['description'] ?? '',
                            $item['oldValues'] ? json_encode($item['oldValues']) : '',
                            $item['newValues'] ? json_encode($item['newValues']) : '',
                            $item['ipAddress'] ?? '',
                            $item['userAgent'] ?? '',
                        ]);
                    }
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array<string, string>  $filters
     */
    protected function filteredQuery(int $companyId, array $filters): Builder
    {
        return SystemLog::query()
            ->where('company_id', $companyId)
            ->when($filters['search'] !== '', function (Builder $query) use ($filters): void {
                $term = '%'.$filters['search'].'%';
                $query->where(function (Builder $inner) use ($term): void {
                    $inner->where('description', 'like', $term)
                        ->orWhere('event', 'like', $term)
                        ->orWhere('actor_name', 'like', $term)
                        ->orWhere('actor_email', 'like', $term)
                        ->orWhere('subject_label', 'like', $term)
                        ->orWhere('ip_address', 'like', $term);
                });
            })
            ->when($filters['category'] !== '', fn (Builder $q) => $q->where('category', $filters['category']))
            ->when($filters['severity'] !== '', fn (Builder $q) => $q->where('severity', $filters['severity']))
            ->when($filters['user_id'] !== '', fn (Builder $q) => $q->where('user_id', $filters['user_id']))
            ->when($filters['date_from'] !== '', fn (Builder $q) => $q->whereDate('created_at', '>=', $filters['date_from']))
            ->when($filters['date_to'] !== '', fn (Builder $q) => $q->whereDate('created_at', '<=', $filters['date_to']));
    }

    /** @return array<string, mixed> */
    protected function transformLog(SystemLog $log): array
    {
        $oldValues = $log->old_values;
        $newValues = $log->new_values;
        $metadata = $log->metadata ?? [];

        if ($oldValues === null && $newValues === null && isset($metadata['changes']) && is_array($metadata['changes'])) {
            [$oldValues, $newValues] = SystemLogService::extractDiffFromLegacyMetadata($metadata);
            unset($metadata['before'], $metadata['changes']);
        }

        return [
            'id' => $log->id,
            'actorName' => $log->actor_name
                ?: SystemLogService::resolveActorName($log->user)
                ?: ($log->user_id ? "User #{$log->user_id}" : 'System'),
            'actorEmail' => $log->actor_email ?: $log->user?->email,
            'actorRole' => $log->actor_role,
            'category' => $log->category ?: SystemLogService::inferCategory($log->event),
            'event' => $log->event,
            'severity' => $log->severity ?: SystemLogService::inferSeverity($log->event),
            'subjectLabel' => $log->subject_label,
            'description' => $log->description,
            'oldValues' => $oldValues ?: null,
            'newValues' => $newValues ?: null,
            'metadata' => $metadata ?: null,
            'ipAddress' => $log->ip_address,
            'userAgent' => $log->user_agent,
            'createdAt' => $log->created_at?->toIso8601String(),
        ];
    }
}
