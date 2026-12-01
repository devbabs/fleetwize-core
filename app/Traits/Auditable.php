<?php

namespace App\Traits;

use App\Models\SystemLog;
use App\Services\SystemLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model): void {
            $model->recordAuditEvent('created', [], $model->filterAuditAttributes($model->getAttributes()));
        });

        static::updated(function (Model $model): void {
            $dirty = $model->filterAuditAttributes($model->getDirty());

            if (empty($dirty)) {
                return;
            }

            $oldValues = [];
            foreach (array_keys($dirty) as $key) {
                $oldValues[$key] = $model->getOriginal($key);
            }

            $model->recordAuditEvent('updated', $oldValues, $dirty);
        });

        static::deleted(function (Model $model): void {
            $model->recordAuditEvent('deleted', $model->filterAuditAttributes($model->getOriginal()), []);
        });
    }

    /**
     * @param  array<string, mixed>  $oldValues
     * @param  array<string, mixed>  $newValues
     */
    protected function recordAuditEvent(string $action, array $oldValues, array $newValues): void
    {
        if ($this instanceof SystemLog) {
            return;
        }

        try {
            $modelSlug = Str::snake(class_basename($this));
            $event = "{$modelSlug}.{$action}";

            $category = property_exists($this, 'auditCategory') && ! empty($this->auditCategory)
                ? (string) $this->auditCategory
                : SystemLogService::inferCategory($event);

            $severity = $action === 'deleted'
                ? 'warning'
                : SystemLogService::inferSeverity($event);

            $label = $this->resolveAuditSubjectLabel();
            $readableModel = Str::headline(class_basename($this));
            $verb = ucfirst($action);

            $log = app(SystemLogService::class)->log(
                event: $event,
                description: "{$verb} {$readableModel}: {$label}.",
                subject: $this,
                metadata: array_filter([
                    'old' => ! empty($oldValues) ? $oldValues : null,
                    'new' => ! empty($newValues) ? $newValues : null,
                ], fn ($v) => $v !== null),
                category: $category,
                severity: $severity,
            );

            if ($log instanceof SystemLog && (! empty($oldValues) || ! empty($newValues))) {
                $log->forceFill([
                    'old_values' => ! empty($oldValues) ? $oldValues : null,
                    'new_values' => ! empty($newValues) ? $newValues : null,
                ])->saveQuietly();
            }
        } catch (\Throwable $e) {
            Log::warning('Audit trait failed to record model event.', [
                'model' => static::class,
                'id' => $this->getKey(),
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function filterAuditAttributes(array $attributes): array
    {
        $excluded = array_merge([
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'created_at',
            'updated_at',
            'deleted_at',
        ], property_exists($this, 'auditExclude') ? (array) $this->auditExclude : []);

        return array_diff_key($attributes, array_flip($excluded));
    }

    protected function resolveAuditSubjectLabel(): string
    {
        foreach (['license_plate', 'name', 'title', 'email'] as $field) {
            if (! empty($this->{$field})) {
                return "{$this->{$field}} (#{$this->getKey()})";
            }
        }

        return "#{$this->getKey()}";
    }
}