<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\School;

use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionEnquiry;
use App\Domain\Attendance\Models\AttendanceCorrection;
use App\Domain\Attendance\Queries\AttendanceRules;
use App\Domain\Attendance\Queries\AttendanceSheet;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Platform\Actions\ManageTicket;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Queries\StudentAccess;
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
    public function dashboard(Request $request, SetupProgress $progress, SubscriptionAccess $access, StudentAccess $students, AttendanceSheet $attendance): JsonResponse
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

        if ($user->checkPermissionTo('student.view')) {
            $data['students'] = $students->visible($user)->where('status', Student::ACTIVE)->count();
        }

        if ($user->checkPermissionTo('attendance.view')) {
            $day = AttendanceRules::today();
            $data['attendance'] = ['date' => $day->toDateString()] + $attendance->overview($day, $students->sections($user, 'attendance.view'));
        }

        if ($user->checkPermissionTo('attendance.correct.approve')) {
            $data['corrections'] = AttendanceCorrection::query()->where('status', 'pending')->count();
        }

        if ($user->checkPermissionTo('enquiry.view')) {
            $data['follow_ups'] = AdmissionEnquiry::query()->due()->count();
        }

        if ($user->checkPermissionTo('application.view')) {
            $data['applications'] = (object) AdmissionApplication::query()->whereIn('status', ['draft', 'submitted', 'verified', 'assessed', 'approved'])
                ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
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
