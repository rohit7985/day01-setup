<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Platform;

use App\Domain\Platform\Actions\ManageSupportAccess;
use App\Domain\Platform\Actions\ManageTicket;
use App\Domain\Platform\Actions\UpdatePlan;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Platform\Models\SupportAccessGrant;
use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Platform\Queries\PlatformOverview;
use App\Domain\Platform\Queries\SystemHealth;
use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Domain\Tenancy\Support\ModuleCatalogue;
use App\Http\Requests\ListRequest;
use App\Http\Requests\Platform\GrantSupportRequest;
use App\Http\Requests\Platform\UpdatePlanRequest;
use App\Http\Requests\Platform\UpdateTicketRequest;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\PlanResource;
use App\Http\Resources\SupportGrantResource;
use App\Http\Resources\TicketResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Platform dashboard, plans, support access, tickets, audit and health. */
class ConsoleController
{
    public function dashboard(PlatformOverview $overview): JsonResponse
    {
        return response()->json(['data' => $overview()]);
    }

    public function health(SystemHealth $health): JsonResponse
    {
        return response()->json(['data' => $health()]);
    }

    /** Public probe for load balancers: up or not, nothing else. */
    public function probe(SystemHealth $health): JsonResponse
    {
        $up = $health->databaseUp();

        return response()->json(['data' => ['status' => $up ? 'ok' : 'unavailable']], $up ? 200 : 503);
    }

    public function plans(): AnonymousResourceCollection
    {
        return PlanResource::collection(SubscriptionPlan::query()->with('modules')->orderBy('sort_order')->get())
            ->additional(['meta' => ['modules' => ModuleCatalogue::ENTERPRISE]]);
    }

    public function updatePlan(UpdatePlanRequest $request, int $plan, UpdatePlan $update): PlanResource
    {
        return new PlanResource($update(SubscriptionPlan::query()->findOrFail($plan), $request->validated()));
    }

    public function auditLogs(ListRequest $request): AnonymousResourceCollection
    {
        // Platform actions and support access only; schools' own trails stay with the schools.
        $query = AuditLog::acrossSchools()->with('actor')
            ->where(static fn ($q) => $q->whereNull('school_id')->orWhereIn('actor_type', ['platform', 'support']))
            ->when($request->filter('action'), static fn ($q, $action) => $q->where('action', $action));

        return AuditLogResource::collection($request->paginate($query, ['action', 'entity_type']));
    }

    public function tickets(ListRequest $request): AnonymousResourceCollection
    {
        $query = SupportTicket::acrossSchools()->with(['school', 'raisedBy'])
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status));

        return TicketResource::collection($request->paginate($query, ['subject'], ['created_at', 'severity']));
    }

    public function updateTicket(UpdateTicketRequest $request, int $ticket, ManageTicket $tickets): TicketResource
    {
        return new TicketResource($tickets->update($ticket, $request->validated())->load(['school', 'raisedBy']));
    }

    public function grants(ListRequest $request): AnonymousResourceCollection
    {
        return SupportGrantResource::collection($request->paginate(SupportAccessGrant::acrossSchools()->with(['school', 'grantee'])));
    }

    /** Grant yourself time-limited, read-only access to one school. */
    public function grant(GrantSupportRequest $request, ManageSupportAccess $access): JsonResponse
    {
        $grant = $access->grant(
            $request->actor(), $request->integer('school_id'), $request->validated('permissions'),
            $request->validated('justification'), $request->integer('ttl_minutes'),
        );

        return (new SupportGrantResource($grant->load(['school', 'grantee'])))->response()->setStatusCode(201);
    }

    /** Use the grant in this session: tenant routes then answer for that school. */
    public function activateGrant(Request $request, int $grant, ManageSupportAccess $access): SupportGrantResource
    {
        /** @var User $admin */
        $admin = $request->user();

        return new SupportGrantResource($access->activate($admin, $grant)->load(['school', 'grantee']));
    }

    public function revokeGrant(int $grant, ManageSupportAccess $access): JsonResponse
    {
        $access->revoke($grant);

        return response()->json(null, 204);
    }
}
