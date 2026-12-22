<?php

declare(strict_types=1);

namespace App\Support\Audit;

use App\Domain\Platform\Models\AuditLog;
use App\Support\Redactor;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;

/** Writes append-only audit rows (NFR-11). Secrets are redacted before storage. */
final class AuditLogger
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        string $action,
        ?Model $entity = null,
        ?array $before = null,
        ?array $after = null,
        ?int $schoolId = null,
        ?int $actorId = null,
    ): AuditLog {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $actorId ??= Auth::id();

        return AuditLog::query()->create([
            'school_id' => $schoolId ?? $this->tenant->id(),
            'actor_user_id' => $actorId,
            'actor_type' => match (true) {
                $actorId === null => 'system',
                $this->tenant->supportGrant() !== null => 'support',
                $request?->is('api/v1/platform/*') === true => 'platform',
                default => 'user',
            },
            'action' => $action,
            'entity_type' => $entity ? Str::snake(class_basename($entity)) : null,
            'entity_id' => $entity?->getKey(),
            'before_json' => $before === null ? null : Redactor::redact($before),
            'after_json' => $after === null ? null : Redactor::redact($after),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            'correlation_id' => Context::get('correlation_id'),
            'created_at' => now(),
        ]);
    }

    /** Save a model and audit exactly the columns that changed. No change, no row. */
    public function saveWithAudit(Model $model, string $action): void
    {
        $changed = array_keys($model->getDirty());

        if ($changed === []) {
            return;
        }

        $before = array_intersect_key($model->getRawOriginal(), array_flip($changed));
        $model->save();
        $this->record($action, $model, $before, array_intersect_key($model->getAttributes(), array_flip($changed)));
    }
}
