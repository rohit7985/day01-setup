<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\School;

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Actions\ManageMember;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Identity\Queries\MemberDirectory;
use App\Domain\Identity\Support\RoleAssignment;
use App\Http\Requests\ListRequest;
use App\Http\Requests\School\InviteMemberRequest;
use App\Http\Requests\School\UpdateMemberRolesRequest;
use App\Http\Requests\School\UpdateMemberStatusRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\MemberResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MemberController
{
    public function index(ListRequest $request, MemberDirectory $directory): AnonymousResourceCollection
    {
        return MemberResource::collection($directory->page($request));
    }

    public function updateRoles(UpdateMemberRolesRequest $request, int $member, ManageMember $manage, MemberDirectory $directory): MemberResource
    {
        $manage->changeRoles($request->actor(), SchoolMembership::query()->findOrFail($member), $request->validated('role_ids'));

        return new MemberResource($directory->find($member));
    }

    public function updateStatus(UpdateMemberStatusRequest $request, int $member, ManageMember $manage, MemberDirectory $directory): MemberResource
    {
        $manage->changeStatus($request->actor(), SchoolMembership::query()->findOrFail($member), $request->string('status')->toString());

        return new MemberResource($directory->find($member));
    }

    /** Invitations that were not accepted or revoked yet. */
    public function invitations(ListRequest $request): AnonymousResourceCollection
    {
        return InvitationResource::collection($request->paginate(UserInvitation::query()->pending(), ['name', 'email']));
    }

    public function invite(InviteMemberRequest $request, InviteMember $invite, RoleAssignment $roles): JsonResponse
    {
        $roles->authorizeRoles($request->actor(), $request->validated('role_ids'));
        $invitation = $invite(
            $request->validated('name'), $request->validated('email'), $request->validated('phone'),
            array_map(intval(...), $request->validated('role_ids')), $request->actor()->id,
        );

        return (new InvitationResource($invitation->refresh()))->response()->setStatusCode(201);
    }

    public function resend(Request $request, int $invitation, InviteMember $invite, RoleAssignment $roles): InvitationResource
    {
        $model = $this->manageable($request, $invitation, $roles);
        $invite->resend($model);

        return new InvitationResource($model->refresh());
    }

    public function revoke(Request $request, int $invitation, InviteMember $invite, RoleAssignment $roles): JsonResponse
    {
        $invite->revoke($this->manageable($request, $invitation, $roles));

        return response()->json(null, 204);
    }

    /** Someone who could not have sent this invitation cannot resend or cancel it either. */
    private function manageable(Request $request, int $id, RoleAssignment $roles): UserInvitation
    {
        $invitation = UserInvitation::query()->findOrFail($id);
        /** @var User $actor */
        $actor = $request->user();
        $roles->authorizeRoles($actor, $invitation->role_ids);

        return $invitation;
    }
}
