<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\School;

use App\Domain\Identity\Actions\ManageRole;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\RoleAssignment;
use App\Http\Requests\School\SaveRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class RoleController
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** All roles of the school. The list is short, so it is not paginated. */
    public function index(): AnonymousResourceCollection
    {
        return RoleResource::collection(Role::forSchool($this->tenant->idOrFail())
            ->with('permissions:id,name')
            ->selectSub('select count(*) from model_has_roles where model_has_roles.role_id = roles.id', 'members_count')
            ->addSelect('roles.*')->orderByDesc('is_system')->orderBy('id')->get());
    }

    /** Roles the signed-in person may give to others. */
    public function assignable(Request $request, RoleAssignment $assignment): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(['data' => $assignment->assignableBy($user)
            ->map(static fn (Role $r): array => ['id' => $r->id, 'slug' => $r->name, 'name' => $r->display_name])->all()]);
    }

    /** Permissions a role may contain, grouped by module. */
    public function permissions(): JsonResponse
    {
        return response()->json(['data' => [
            'modules' => PermissionCatalogue::SCHOOL,
            'owner_only' => PermissionCatalogue::OWNER_ONLY,
        ]]);
    }

    public function store(SaveRoleRequest $request, ManageRole $manage): JsonResponse
    {
        return (new RoleResource($manage->create($request->actor(), $request->validated())->load('permissions')))
            ->response()->setStatusCode(201);
    }

    public function update(SaveRoleRequest $request, int $role, ManageRole $manage): RoleResource
    {
        return new RoleResource($manage->update($request->actor(), $this->find($role), $request->validated())->load('permissions'));
    }

    public function destroy(int $role, ManageRole $manage): JsonResponse
    {
        $manage->delete($this->find($role));

        return response()->json(null, 204);
    }

    private function find(int $id): Role
    {
        return Role::forSchool($this->tenant->idOrFail())->findOrFail($id);
    }
}
