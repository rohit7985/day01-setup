<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\RoleCatalogue;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/** Creates the permission catalogue, the platform role and each school's 16 default roles. Idempotent. */
final class ProvisionRoles
{
    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function catalogue(): void
    {
        Permission::query()->insertOrIgnore(array_map(
            static fn (string $name): array => [
                'name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now(),
            ],
            PermissionCatalogue::all(),
        ));

        // Rows written before the catalogue existed used the display name as `name`.
        Role::query()->whereNull('school_id')->where('name', 'Platform Super Admin')
            ->update(['name' => RoleCatalogue::PLATFORM_ADMIN]);

        $role = Role::query()->firstOrCreate(
            ['name' => RoleCatalogue::PLATFORM_ADMIN, 'guard_name' => 'web', 'school_id' => null],
        );
        $role->update(['display_name' => 'Platform Super Admin', 'is_system' => true]);
        $this->grant([$role->id => PermissionCatalogue::PLATFORM]);
    }

    public function forSchool(int $schoolId): void
    {
        $grants = [];

        foreach (RoleCatalogue::SCHOOL_ROLES as $slug => $displayName) {
            $role = Role::query()->firstOrCreate(
                ['name' => $slug, 'guard_name' => 'web', 'school_id' => $schoolId],
                ['display_name' => $displayName, 'is_system' => true],
            );
            $grants[$role->id] = RoleCatalogue::permissionsFor($slug);
        }

        $this->grant($grants);
    }

    public function assignPlatformAdmin(User $user): void
    {
        $role = Role::query()->whereNull('school_id')->where('name', RoleCatalogue::PLATFORM_ADMIN)->firstOrFail();

        DB::table('model_has_roles')->insertOrIgnore([
            'role_id' => $role->id,
            'model_type' => $user->getMorphClass(),
            'model_id' => $user->id,
            'school_id' => TenantContext::PLATFORM_TEAM,
        ]);
    }

    /** @param array<int, list<string>> $grants role id => permission names */
    private function grant(array $grants): void
    {
        /** @var array<string, int> $ids */
        $ids = Permission::query()->pluck('id', 'name')->all();
        $rows = [];

        foreach ($grants as $roleId => $permissions) {
            foreach ($permissions as $permission) {
                $rows[] = ['permission_id' => $ids[$permission], 'role_id' => $roleId];
            }
        }

        DB::transaction(static function () use ($grants, $rows): void {
            DB::table('role_has_permissions')->whereIn('role_id', array_keys($grants))->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('role_has_permissions')->insert($chunk);
            }
        });

        $this->registrar->forgetCachedPermissions();
    }
}
