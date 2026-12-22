<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope enforcing tenant isolation (ADR-002, FR-TEN-7).
 *
 * - Context set   → every query is constrained to that school_id.
 * - No context    → tenant models return NO rows (deny by default).
 *
 * Platform code that legitimately crosses tenants (platform admin, seeds)
 * must opt out explicitly with withoutGlobalScope() — auditable in review.
 */
/** @implements Scope<Model> */
final class SchoolScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        // Resolved from the container at query time so the scope always sees
        // the *current* request's context (scoped singleton), regardless of
        // how Eloquent instantiates the scope class.
        $schoolId = app(TenantContext::class)->id();

        if ($schoolId === null) {
            // Deny by default: no tenant context ⇒ no tenant rows visible.
            $builder->whereRaw('1 = 0');

            return;
        }

        $builder->where($model->qualifyColumn('school_id'), $schoolId);
    }
}
