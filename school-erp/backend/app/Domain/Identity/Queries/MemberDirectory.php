<?php

declare(strict_types=1);

namespace App\Domain\Identity\Queries;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Http\Requests\ListRequest;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Members of the active school with the roles they hold in this school. */
final class MemberDirectory
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return LengthAwarePaginator<int, SchoolMembership> */
    public function page(ListRequest $request): LengthAwarePaginator
    {
        $query = SchoolMembership::query()
            ->select('school_memberships.*')
            ->join('users', 'users.id', '=', 'school_memberships.user_id')
            ->with('user')
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('school_memberships.status', $status))
            ->when($request->filter('role_id'), fn ($q, $roleId) => $q->whereIn('school_memberships.user_id', DB::table('model_has_roles')
                ->where('school_id', $this->tenant->idOrFail())->where('role_id', $roleId)->select('model_id')));

        $page = $request->paginate($query, ['users.name', 'users.email'], ['name', 'joined_at'], 'name');
        $this->attachRoles(collect($page->items()));

        return $page;
    }

    public function find(int $id): SchoolMembership
    {
        $member = SchoolMembership::query()->with('user')->findOrFail($id);
        $this->attachRoles(collect([$member]));

        return $member;
    }

    /** @param Collection<int, SchoolMembership> $members */
    private function attachRoles(Collection $members): void
    {
        $pairs = DB::table('model_has_roles')
            ->where('school_id', $this->tenant->idOrFail())
            ->where('model_type', (new User)->getMorphClass())
            ->whereIn('model_id', $members->pluck('user_id'))
            ->get(['model_id', 'role_id'])->groupBy('model_id');
        $roles = Role::forSchool($this->tenant->idOrFail())->orderBy('id')->get()->keyBy('id');

        foreach ($members as $member) {
            $member->setRelation('schoolRoles', ($pairs[$member->user_id] ?? collect())
                ->map(static fn (object $pair): ?Role => $roles[$pair->role_id] ?? null)->filter()->values());
        }
    }
}
