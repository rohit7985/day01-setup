<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Models\School;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Every tenant-owned model uses this trait (ADR-002):
 *  - reads are limited to the active school, and match nothing when no school is active;
 *  - creates take school_id from the active context;
 *  - a school_id that contradicts the active context, or changes later, is refused.
 */
trait BelongsToSchool
{
    public static function bootBelongsToSchool(): void
    {
        static::addGlobalScope(new SchoolScope);

        static::creating(static function (Model $model): void {
            $context = app(TenantContext::class);
            $given = $model->getAttribute('school_id');

            if ($given === null) {
                if (! $context->has()) {
                    throw new RuntimeException('Refusing to create '.$model::class.' without tenant context or explicit school_id (ADR-002).');
                }

                $model->setAttribute('school_id', $context->idOrFail());

                return;
            }

            if ($context->has() && (int) $given !== $context->idOrFail()) {
                throw new RuntimeException('Refusing to create '.$model::class.' for a school other than the active one (ADR-002).');
            }
        });

        static::updating(static function (Model $model): void {
            if ($model->isDirty('school_id')) {
                throw new RuntimeException('school_id of '.$model::class.' is immutable (ADR-002).');
            }
        });
    }

    /**
     * Deliberate cross-tenant query. Allowed only in platform/identity code;
     * tests/Feature/Architecture enforces where it may appear.
     *
     * @return Builder<static>
     */
    public static function acrossSchools(): Builder
    {
        return static::query()->withoutGlobalScope(SchoolScope::class);
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }
}
