<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Platform;

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Platform\Queries\SchoolUsage;
use App\Domain\Tenancy\Actions\ChangeSchoolStatus;
use App\Domain\Tenancy\Actions\OnboardSchool;
use App\Domain\Tenancy\Actions\SubscriptionLedger;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\Subscription;
use App\Http\Requests\ListRequest;
use App\Http\Requests\Platform\OnboardSchoolRequest;
use App\Http\Requests\Platform\SuspendSchoolRequest;
use App\Http\Requests\Platform\UpdateSubscriptionRequest;
use App\Http\Resources\InvitationResource;
use App\Http\Resources\SchoolResource;
use App\Http\Resources\SubscriptionResource;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;

/** Tenant administration. Shows setup and billing facts, never school records. */
class SchoolController
{
    public function index(ListRequest $request): AnonymousResourceCollection
    {
        $query = School::query()->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status));

        return SchoolResource::collection($request->paginate($query, ['name', 'code', 'city'], ['name', 'created_at']));
    }

    /** Creates the school with its roles, main branch and trial, and emails the owner an invitation. */
    public function store(OnboardSchoolRequest $request, OnboardSchool $onboard): JsonResponse
    {
        $data = $request->validated();
        $school = $onboard(
            Arr::except($data, ['owner', 'plan_id', 'billing_cycle']),
            $data['owner'], (int) $data['plan_id'], $data['billing_cycle'], $request->actor()->id,
        );

        return (new SchoolResource($school->refresh()))->response()->setStatusCode(201);
    }

    public function show(int $school, SchoolUsage $usage): JsonResponse
    {
        $model = School::query()->findOrFail($school);

        return response()->json(['data' => [
            'school' => new SchoolResource($model),
            'suspension_reason' => $model->suspension_reason,
            'subscription' => new SubscriptionResource(
                Subscription::acrossSchools()->with('plan.modules')->where('school_id', $school)->firstOrFail(),
            ),
            'usage' => $usage($school),
            'pending_owner_invitation' => ($invitation = $usage->pendingOwnerInvitation($school)) === null
                ? null : new InvitationResource($invitation),
        ]]);
    }

    public function suspend(SuspendSchoolRequest $request, int $school, ChangeSchoolStatus $status): SchoolResource
    {
        return new SchoolResource($status->suspend($school, $request->string('reason')->toString()));
    }

    public function resume(int $school, ChangeSchoolStatus $status): SchoolResource
    {
        return new SchoolResource($status->resume($school));
    }

    public function resendOwnerInvitation(int $school, SchoolUsage $usage, InviteMember $invite, TenantContext $tenant): InvitationResource
    {
        /** @var UserInvitation $invitation */
        $invitation = $usage->pendingOwnerInvitation($school) ?? abort(404);
        $tenant->runFor($school, static fn () => $invite->resend($invitation));

        return new InvitationResource(UserInvitation::acrossSchools()->findOrFail($invitation->id));
    }

    public function updateSubscription(UpdateSubscriptionRequest $request, int $school, SubscriptionLedger $ledger): SubscriptionResource
    {
        return new SubscriptionResource($ledger->change($school, $request->validated()));
    }

    public function subscriptions(ListRequest $request): AnonymousResourceCollection
    {
        $query = Subscription::acrossSchools()->with(['plan.modules', 'school'])
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status));

        return SubscriptionResource::collection($request->paginate($query, [], ['created_at', 'trial_ends_at', 'current_period_end']));
    }
}
