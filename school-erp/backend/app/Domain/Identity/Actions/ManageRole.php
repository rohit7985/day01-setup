<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\RoleAssignment;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Custom roles of the active school (USER_ROLES_PERMISSIONS §7.1). Default roles can only be renamed. */
final class ManageRole
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly RoleAssignment $assignment,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array{display_name: string, description?: string|null, permissions: list<string>} $data */
    public function create(User $actor, array $data): Role
    {
        $this->authorizePermissions($actor, $data['permissions']);
        $this->ensureUniqueName($data['display_name']);

        return DB::transaction(function () use ($data): Role {
            $role = Role::query()->create([
                'name' => 'custom_'.Str::lower((string) Str::ulid()),
                'guard_name' => 'web',
                'school_id' => $this->tenant->idOrFail(),
                'display_name' => $data['display_name'],
                'description' => $data['description'] ?? null,
                'is_system' => false,
            ]);
            $role->syncPermissions($data['permissions']);
            $this->audit->record('role.created', $role, after: $data);

            return $role;
        });
    }

    /** @param array{display_name?: string, description?: string|null, permissions?: list<string>} $data */
    public function update(User $actor, Role $role, array $data): Role
    {
        $before = $role->permissions()->pluck('name')->sort()->values()->all();

        if (isset($data['permissions'])) {
            if ($role->is_system) {
                throw ProblemException::conflict('system-role');
            }

            // Both sets are checked, so an admin cannot edit away an owner-only grant either.
            $this->authorizePermissions($actor, [...$data['permissions'], ...array_intersect($before, PermissionCatalogue::OWNER_ONLY)]);
        }

        if (isset($data['display_name'])) {
            $this->ensureUniqueName($data['display_name'], $role->id);
        }

        return DB::transaction(function () use ($role, $data, $before): Role {
            $role->fill(array_intersect_key($data, array_flip(['display_name', 'description'])));
            $this->audit->saveWithAudit($role, 'role.updated');

            if (isset($data['permissions'])) {
                $role->syncPermissions($data['permissions']);
                $after = collect($data['permissions'])->sort()->values()->all();

                if ($after !== $before) {
                    $this->audit->record('role.permissions_changed', $role, ['permissions' => $before], ['permissions' => $after]);
                }
            }

            return $role;
        });
    }

    public function delete(Role $role): void
    {
        if ($role->is_system) {
            throw ProblemException::conflict('system-role');
        }

        DB::transaction(function () use ($role): void {
            $assigned = DB::table('model_has_roles')->where('role_id', $role->id)->lockForUpdate()->exists()
                || UserInvitation::query()->pending()->whereJsonContains('role_ids', $role->id)->exists();

            if ($assigned) {
                throw ProblemException::conflict('role-in-use');
            }

            $this->audit->record('role.deleted', $role, before: ['display_name' => $role->display_name]);
            $role->delete();
        });
    }

    /** @param list<string> $permissions */
    private function authorizePermissions(User $actor, array $permissions): void
    {
        $restricted = array_values(array_intersect($permissions, PermissionCatalogue::OWNER_ONLY));

        if ($restricted === []) {
            return;
        }

        if (! $this->assignment->rolesOf($actor->id)->contains('name', RoleCatalogue::OWNER)) {
            throw ProblemException::field('permissions', 'permissions_owner_only', ['permissions' => implode(', ', $restricted)]);
        }
    }

    private function ensureUniqueName(string $displayName, ?int $exceptId = null): void
    {
        $taken = Role::forSchool($this->tenant->idOrFail())->where('display_name', $displayName)
            ->when($exceptId, static fn ($q, $id) => $q->whereKeyNot($id))->exists();

        if ($taken) {
            throw ProblemException::field('display_name', 'role_name_taken');
        }
    }
}
