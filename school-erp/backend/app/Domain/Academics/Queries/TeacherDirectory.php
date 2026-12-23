<?php

declare(strict_types=1);

namespace App\Domain\Academics\Queries;

use App\Domain\Identity\Models\SchoolMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/** Active members who can be given a class: anyone with a role beyond student or parent. */
final class TeacherDirectory
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return Builder<SchoolMembership> */
    public function query(): Builder
    {
        return SchoolMembership::query()->where('school_memberships.status', SchoolMembership::STATUS_ACTIVE)
            ->whereExists(fn (QueryBuilder $q) => $q->from('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->whereColumn('model_has_roles.model_id', 'school_memberships.user_id')
                ->where('model_has_roles.school_id', $this->tenant->idOrFail())
                ->whereNotIn('roles.name', ['student', 'parent_guardian']));
    }
}
