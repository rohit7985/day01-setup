<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Queries\SetupProgress;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/** School state machine: onboarding → active ⇄ suspended (DATABASE_DESIGN §8). */
final class ChangeSchoolStatus
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditLogger $audit,
        private readonly SetupProgress $progress,
    ) {}

    public function suspend(int $schoolId, string $reason): School
    {
        return $this->transition($schoolId, [School::STATUS_ONBOARDING, School::STATUS_ACTIVE], School::STATUS_SUSPENDED, $reason);
    }

    public function resume(int $schoolId): School
    {
        return $this->transition($schoolId, [School::STATUS_SUSPENDED], School::STATUS_ACTIVE);
    }

    /** Owner finishes setup. Repeating it is harmless (W1). */
    public function completeSetup(): School
    {
        $school = School::query()->findOrFail($this->tenant->idOrFail());

        if ($school->status === School::STATUS_ACTIVE) {
            return $school;
        }

        if (! ($this->progress)()['ready']) {
            throw ProblemException::conflict('setup-incomplete');
        }

        return $this->transition($school->id, [School::STATUS_ONBOARDING], School::STATUS_ACTIVE);
    }

    /** @param list<string> $from */
    private function transition(int $schoolId, array $from, string $to, ?string $reason = null): School
    {
        return $this->tenant->runFor($schoolId, fn (): School => DB::transaction(function () use ($schoolId, $from, $to, $reason): School {
            $school = School::query()->lockForUpdate()->findOrFail($schoolId);

            if (! in_array($school->status, $from, true)) {
                throw ProblemException::conflict('school-state');
            }

            $school->fill(['status' => $to, 'suspension_reason' => $reason]);
            $this->audit->saveWithAudit($school, 'school.'.($to === School::STATUS_SUSPENDED ? 'suspended' : 'activated'));

            return $school;
        }));
    }
}
