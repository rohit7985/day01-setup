<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\School;

use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Platform\Actions\ManageTicket;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Students\Models\Student;
use App\Domain\Tenancy\Models\SchoolBranch;
use App\Domain\Tenancy\Queries\SetupProgress;
use App\Domain\Tenancy\Support\SubscriptionAccess;
use App\Http\Requests\ListRequest;
use App\Http\Requests\School\OpenTicketRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\SubscriptionResource;
use App\Http\Resources\TicketResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Dashboard, subscription, audit trail and support tickets of the active school. */
class OverviewController
{
    /** Each block appears only for people who may open the page behind it. */
    public function dashboard(Request $request, SetupProgress $progress, SubscriptionAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = [];

        if ($user->checkPermissionTo('member.view')) {
            $data['members'] = [
                'active' => SchoolMembership::query()->where('status', SchoolMembership::STATUS_ACTIVE)->count(),
                'suspended' => SchoolMembership::query()->where('status', SchoolMembership::STATUS_SUSPENDED)->count(),
                'pending_invitations' => UserInvitation::query()->pending()->count(),
            ];
        }

        if ($user->checkPermissionTo('branch.view')) {
            $data['branches'] = SchoolBranch::query()->where('status', 'active')->count();
        }

        if ($user->checkPermissionTo('subscription.view')) {
            $data['subscription'] = new SubscriptionResource($access->current());
        }

        if ($user->checkPermissionTo('school.update')) {
            $data['setup'] = $progress();
        }

        return response()->json(['data' => (object) $data]);
    }

    public function subscription(SubscriptionAccess $access): JsonResponse
    {
        return response()->json(['data' => [
            'subscription' => new SubscriptionResource($access->current()),
            // Staff usage joins here in Phase 3.
            'usage' => ['branches' => SchoolBranch::query()->count(), 'students' => Student::query()->where('status', Student::ACTIVE)->count()],
        ]]);
    }

    public function auditLogs(ListRequest $request): AnonymousResourceCollection
    {
        $query = AuditLog::query()->with('actor')
            ->when($request->filter('action'), static fn ($q, $action) => $q->where('action', $action))
            ->when($request->filter('from'), static fn ($q, $from) => $q->where('created_at', '>=', now()->parse($from, config('erp.timezone'))->startOfDay()->utc()))
            ->when($request->filter('to'), static fn ($q, $to) => $q->where('created_at', '<=', now()->parse($to, config('erp.timezone'))->endOfDay()->utc()));

        return AuditLogResource::collection($request->paginate($query, ['action', 'entity_type']));
    }

    public function tickets(ListRequest $request): AnonymousResourceCollection
    {
        $query = SupportTicket::query()->with('raisedBy')
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status));

        return TicketResource::collection($request->paginate($query, ['subject']));
    }

    public function openTicket(OpenTicketRequest $request, ManageTicket $tickets): JsonResponse
    {
        return (new TicketResource($tickets->open($request->actor(), $request->validated())->refresh()->load('raisedBy')))
            ->response()->setStatusCode(201);
    }
}
