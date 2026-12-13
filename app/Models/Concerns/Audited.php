<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Records in the audit log each create, update, delete and restore a signed-in
 * person makes to the model. A model lists attributes not worth recording (its
 * own monitoring state, say) in auditIgnored().
 */
trait Audited
{
    /** Never recorded: bookkeeping columns. */
    private const AUDIT_ALWAYS_IGNORED = ['created_at', 'updated_at', 'remember_token'];

    public static function bootAudited(): void
    {
        static::created(function ($model): void {
            if (in_array('created', $model->auditEvents(), true)) {
                app(AuditLogger::class)->record($model, 'created');
            }
        });

        static::updated(function ($model): void {
            $logger = app(AuditLogger::class);
            $changes = $logger->diff($model, [...self::AUDIT_ALWAYS_IGNORED, ...$model->auditIgnored()]);

            if ($changes === []) {
                return;
            }

            // A soft delete or restore is an update of deleted_at: record it as that.
            if (array_keys($changes) === ['deleted_at']) {
                return;
            }

            $logger->record($model, 'updated', $changes);
        });

        static::deleted(fn ($model) => app(AuditLogger::class)->record(
            $model,
            in_array(SoftDeletes::class, class_uses_recursive($model), true) && $model->isForceDeleting() ? 'force deleted' : 'deleted',
        ));

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('restored', fn ($model) => app(AuditLogger::class)->record($model, 'restored'));
        }
    }

    /**
     * The events this model records; a lazily created singleton leaves out
     * "created", since nobody chose to create it.
     *
     * @return list<string>
     */
    public function auditEvents(): array
    {
        return ['created', 'updated', 'deleted', 'restored'];
    }

    /**
     * Attributes this model does not record.
     *
     * @return list<string>
     */
    public function auditIgnored(): array
    {
        return [];
    }
}
