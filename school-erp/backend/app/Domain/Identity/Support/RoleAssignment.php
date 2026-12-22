<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Models\User;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Who may hand out which role (USER_ROLES_PERMISSIONS §7.2). All lookups stay inside the active school. */
final class RoleAssignment
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return Collection<int, Role> */
    public function assignableBy(User $actor): Collection
    {
        $roles = Role::forSchool($this->tenant->idOrFail())->with('permissions:id,name')->orderBy('id')->get();
        $held = $this->rolesOf($actor->id)->pluck('name');

        if ($held->contains(RoleCatalogue::OWNER)) {
            return $roles;
        }

        if ($held->contains(RoleCatalogue::ADMIN)) {
            return $roles->reject(static fn (Role $role): bool => $role->permissions->pluck('name')
                ->intersect(PermissionCatalogue::OWNER_ONLY)->isNotEmpty())->values();
        }

        if ($held->contains(RoleCatalogue::PRINCIPAL)) {
            return $roles->whereIn('name', RoleCatalogue::TEACHERS)->values();
        }

        $own = $actor->getAllPermissions()->pluck('name');

        return $roles->filter(static fn (Role $role): bool => $role->permissions->pluck('name')->diff($own)->isEmpty())->values();
    }

    /**
     * @param  list<int>  $roleIds
     * @return Collection<int, Role>
     */
    public function authorizeRoles(User $actor, array $roleIds): Collection
    {
        $roles = $this->assignableBy($actor)->whereIn('id', $roleIds)->values();

        if ($roles->count() !== count(array_unique($roleIds))) {
            throw ProblemException::field('role_ids', 'role_not_assignable');
        }

        return $roles;
    }

    /** An actor may manage someone only if they could have assigned every role that person holds. */
    public function authorizeTarget(User $actor, SchoolMembership $member): void
    {
        if ($member->user_id === $actor->id) {
            throw ProblemException::forbidden('own-membership');
        }

        $assignable = $this->assignableBy($actor)->pluck('id');

        if ($this->rolesOf($member->user_id)->pluck('id')->diff($assignable)->isNotEmpty()) {
            throw ProblemException::forbidden();
        }
    }

    /** @return Collection<int, Role> */
    public function rolesOf(int $userId): Collection
    {
        return Role::forSchool($this->tenant->idOrFail())
            ->whereIn('id', DB::table('model_has_roles')
                ->where('school_id', $this->tenant->idOrFail())
                ->where('model_type', (new User)->getMorphClass())
                ->where('model_id', $userId)
                ->select('role_id'))
            ->get();
    }

    /**
     * Replace a user's roles in the active school.
     *
     * @param  Collection<int, Role>  $roles
     */
    public function sync(int $userId, Collection $roles): void
    {
        $schoolId = $this->tenant->idOrFail();
        $type = (new User)->getMorphClass();

        DB::table('model_has_roles')
            ->where(['school_id' => $schoolId, 'model_type' => $type, 'model_id' => $userId])
            ->delete();

        DB::table('model_has_roles')->insert($roles->map(static fn (Role $role): array => [
            'role_id' => $role->id, 'model_type' => $type, 'model_id' => $userId, 'school_id' => $schoolId,
        ])->all());
    }

    /** Refuse a change that would leave the school with no active owner. Call inside a transaction. */
    public function ensureAnotherOwner(int $exceptUserId): void
    {
        $schoolId = $this->tenant->idOrFail();

        $others = DB::table('school_memberships')
            ->join('model_has_roles', static fn ($join) => $join
                ->on('model_has_roles.model_id', '=', 'school_memberships.user_id')
                ->on('model_has_roles.school_id', '=', 'school_memberships.school_id'))
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('school_memberships.school_id', $schoolId)
            ->where('school_memberships.status', SchoolMembership::STATUS_ACTIVE)
            ->where('school_memberships.user_id', '!=', $exceptUserId)
            ->where('roles.name', RoleCatalogue::OWNER)
            ->lockForUpdate()
            ->count();

        if ($others === 0) {
            throw ProblemException::conflict('last-owner');
        }
    }
}
