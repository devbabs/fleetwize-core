<?php

namespace App\Services;

use App\Models\Company;
use App\Models\SystemLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * On-demand REST pulls against the self-hosted Traccar instance — used for
 * an admin "force refresh" or backfilling state outside the normal webhook
 * flow (see App\Jobs\ProcessTrackerTelemetry for the primary ingestion path).
 */
class SystemLogService
{
    /** @var array<int, string> */
    public const IGNORED_DIFF_KEYS = [
        'updated_at',
        'created_at',
        'deleted_at',
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'last_trip_sync_at',
    ];

    public function log(
        string $event,
        ?string $description = null,
        ?Model $subject = null,
        array $metadata = [],
        ?Company $company = null,
        ?Request $request = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $category = null,
        ?string $severity = null,
        ?string $subjectLabel = null,
        ?User $actor = null,
    ): SystemLog {
        $request ??= app()->runningInConsole() ? null : request();
        $user = $actor ?? $request?->user() ?? Auth::user();

        $companyId = $company?->id
            ?? $request?->attributes->get('company')?->id
            ?? ($subject && isset($subject->company_id) ? $subject->company_id : null);
            ?? ($subject && method_exists($subject, 'vehicle') ? $subject->vehicle?->company_id : null);

        // Normalize legacy metadata['before'] + metadata['changes'] into clean diffs
        if ($oldValues === null && $newValues === null && isset($metadata['changes']) && is_array($metadata['changes'])) {
            [$oldValues, $newValues] = self::extractDiffFromLegacyMetadata($metadata);
            unset($metadata['before'], $metadata['changes']);
        } else {
            $oldValues = self::sanitizeValues($oldValues);
            $newValues = self::sanitizeValues($newValues);
        }

        $actorName = self::resolveActorName($user);
        $actorRole = $this->resolveActorRole($user, $companyId);

        return SystemLog::create([
            'company_id' => $companyId,
            'user_id' => $user?->getKey(),
            'actor_name' => $actorName ?? (app()->runningInConsole() ? 'System (Background)' : null),
            'actor_email' => $user?->email,
            'actor_role' => $actorRole,
            'category' => $category ?? self::inferCategory($event),
            'event' => $event,
            'severity' => $severity ?? self::inferSeverity($event),
            'description' => $description,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $subjectLabel ?? self::resolveSubjectLabel($subject),
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => $this->resolveClientIp($request),
            'user_agent' => $request?->userAgent(),
            'metadata' => $metadata ?: null,
        ]);
    }

    public static function resolveActorName(?User $user): ?string
    {
        if (! $user) {
            return null;
        }

        if (! empty($user->name)) {
            return (string) $user->name;
        }

        $fullName = trim(($user->first_name ?? '').' '.($user->last_name ?? ''));

        if ($fullName !== '') {
            return $fullName;
        }

        return $user->email ?: "User #{$user->getKey()}";
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>|null}
     */
    public static function extractDiffFromLegacyMetadata(array $metadata): array
    {
        $changes = Arr::except($metadata['changes'] ?? [], self::IGNORED_DIFF_KEYS);
        $before = is_array($metadata['before'] ?? null) ? $metadata['before'] : [];

        if ($changes === []) {
            return [null, null];
        }

        $old = [];
        $new = [];

        foreach ($changes as $key => $newValue) {
            $old[$key] = $before[$key] ?? null;
            $new[$key] = $newValue;
        }

        return [$old, $new];
    }

    /**
     * @param  array<string, mixed>|null  $values
     * @return array<string, mixed>|null
     */
    public static function sanitizeValues(?array $values): ?array
    {
        if (! $values) {
            return null;
        }

        $cleaned = Arr::except($values, self::IGNORED_DIFF_KEYS);

        return $cleaned ?: null;
    }

    public static function inferCategory(string $event): string
    {
        $prefix = Str::before($event, '.');

        return match ($prefix) {
            'auth', 'login', 'logout', 'password', 'passkey', '2fa' => 'auth',
            'vehicle', 'vehicles' => 'vehicle',
            'driver', 'drivers', 'staff', 'user', 'users' => 'staff',
            'role', 'roles', 'permission', 'permissions' => 'security',
            'geofence', 'geofences' => 'geofence',
            'alarm', 'alarms', 'alert', 'alerts' => 'alarm',
            'maintenance' => 'maintenance',
            'fuel', 'expense', 'expenses' => 'expense',
            'document', 'documents' => 'document',
            'command', 'tracker' => 'command',
            'report', 'reports', 'export' => 'report',
            'settings', 'company' => 'settings',
            default => $prefix !== '' ? $prefix : 'general',
        };
    }

    public static function inferSeverity(string $event): string
    {
        $lower = strtolower($event);

        if (Str::contains($lower, ['immobilize', 'shutdown', 'engine_stop', 'lockout', 'role.deleted', 'permission'])) {
            return 'critical';
        }

        if (Str::contains($lower, ['deleted', 'failed', 'reset', 'role.', 'cleared', 'revoked', 'disabled', 'settings.updated'])) {
            return 'warning';
        }

        return 'info';
    }

    public static function resolveSubjectLabel(?Model $subject): ?string
    {
        if (! $subject) {
            return null;
        }

        $base = class_basename($subject);

        foreach (['license_plate', 'name', 'title', 'email'] as $attr) {
            $value = $subject->getAttribute($attr);
            if (is_string($value) && trim($value) !== '') {
                return "{$base}: {$value}";
            }
        }

        $fullName = trim(($subject->getAttribute('first_name') ?? '').' '.($subject->getAttribute('last_name') ?? ''));
        if ($fullName !== '') {
            return "{$base}: {$fullName}";
        }

        return "{$base} #{$subject->getKey()}";
    }

    protected function resolveClientIp(?Request $request): ?string
    {
        if (! $request) {
            return null;
        }

        $cfIp = $request->header('CF-Connecting-IP');
        if (is_string($cfIp) && filter_var($cfIp, FILTER_VALIDATE_IP)) {
            return $cfIp;
        }

        return $request->ip();
    }

    protected function resolveActorRole(?User $user, ?int $companyId): ?string
    {
        if (! $user) {
            return null;
        }

        if ($companyId) {
            $companyRole = DB::table('company_users')
                ->where('company_id', $companyId)
                ->where('user_id', $user->getKey())
                ->value('role');

            if ($companyRole) {
                return (string) $companyRole;
            }
        }

        return $user->getAttribute('role') ? (string) $user->getAttribute('role') : null;
    }
}
