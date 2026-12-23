<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Support\SubscriptionAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Corrections, leaving and coming back. */
final class ManageStudent
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SubscriptionAccess $plan,
        private readonly PlaceStudent $place,
    ) {}

    /** @param array<string, mixed> $data */
    public function update(Student $student, array $data): Student
    {
        $student->fill($data);
        $this->audit->saveWithAudit($student, 'student.updated');

        return $student;
    }

    public function leave(Student $student, string $status, CarbonImmutable $on, string $reason): Student
    {
        return DB::transaction(function () use ($student, $status, $on, $reason): Student {
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);

            if ($student->status !== Student::ACTIVE) {
                throw ProblemException::conflict('student-left');
            }

            if ($on->lt($student->admitted_on)) {
                throw ProblemException::field('left_on', 'left_before_admitted');
            }

            // Only open years: a closed year's row is history.
            StudentEnrollment::query()->where('student_id', $student->id)->whereNull('ends_on')
                ->whereHas('academicSession', static fn ($q) => $q->where('status', '!=', 'closed'))
                ->get()->each(static fn (StudentEnrollment $row) => $row->update(['ends_on' => $on, 'roll_no' => null]));
            $student->forceFill(['status' => $status, 'left_on' => $on, 'leaving_reason' => $reason]);
            $this->audit->saveWithAudit($student, 'student.left');

            return $student;
        });
    }

    public function comeBack(Student $student, Section $section, int $actorId): Student
    {
        return DB::transaction(function () use ($student, $section, $actorId): Student {
            Subscription::query()->lockForUpdate()->first();
            $student = Student::query()->lockForUpdate()->findOrFail($student->id);

            if ($student->status === Student::ACTIVE) {
                throw ProblemException::conflict('student-active');
            }

            $this->plan->assertBelowLimit('students', Student::query()->where('status', Student::ACTIVE)->count());
            $year = $section->schoolClass->academic_session_id;
            $place = StudentEnrollment::query()->where('student_id', $student->id)->where('academic_session_id', $year)->first();

            if ($place === null) {
                $this->place->create($student, $section, StudentEnrollment::NEW, $actorId, null, now(config('erp.timezone'))->toImmutable());
            } else {
                $this->place->move($place, $section, null);
                $place->update(['ends_on' => null]);
            }

            $student->forceFill(['status' => Student::ACTIVE, 'left_on' => null, 'leaving_reason' => null]);
            $this->audit->saveWithAudit($student, 'student.returned');

            return $student;
        });
    }
}
