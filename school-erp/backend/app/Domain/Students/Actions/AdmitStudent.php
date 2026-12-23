<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Tenancy\Actions\NextNumber;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Support\SubscriptionAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Puts a child on the register: student, guardians, consent and a place in a section, all or nothing. */
final class AdmitStudent
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NextNumber $next,
        private readonly SubscriptionAccess $plan,
        private readonly ManageGuardians $guardians,
        private readonly RecordConsent $consent,
        private readonly PlaceStudent $place,
    ) {}

    /**
     * @param  array<string, mixed>  $data  student fields, plus section_id, roll_no, guardians[], consents[]
     */
    public function __invoke(array $data, int $actorId, bool $allowDuplicate = false): Student
    {
        return DB::transaction(function () use ($data, $actorId, $allowDuplicate): Student {
            // The lock makes two admissions at the same moment count each other.
            Subscription::query()->lockForUpdate()->first();
            $this->plan->assertBelowLimit('students', Student::query()->where('status', Student::ACTIVE)->count());

            if (! $allowDuplicate) {
                $this->assertNotOnRegister($data);
            }

            $section = Section::query()->with('schoolClass.academicSession')->findOrFail($data['section_id']);
            $admittedOn = CarbonImmutable::parse($data['admitted_on'] ?? now(config('erp.timezone'))->toDateString());
            $student = new Student(Arr::only($data, (new Student)->getFillable()));
            $student->fill([
                'admitted_on' => $admittedOn, 'created_by' => $actorId,
                'admission_number' => $data['admission_number'] ?? ($this->next)('admission', (string) $section->schoolClass->academicSession->start_date->year, '',
                    static fn (string $number): bool => Student::query()->where('admission_number', $number)->exists()),
            ])->save();

            $this->place->create($student, $section, StudentEnrollment::NEW, $actorId, $data['roll_no'] ?? null, $admittedOn);

            foreach (array_values($data['guardians']) as $index => $guardian) {
                $this->guardians->attach($student, ['is_primary' => $index === 0] + $guardian);
            }

            // Names and contacts stay out of the log; it points to the record instead.
            $this->audit->record('student.admitted', $student, after: ['admission_number' => $student->admission_number, 'section_id' => $section->id]);

            if (($data['consents'] ?? []) !== []) {
                $this->consent->set($student, $data['consents'], $student->guardians()->firstOrFail()->id, $actorId);
            }

            return $student;
        });
    }

    /** @param array<string, mixed> $data */
    private function assertNotOnRegister(array $data): void
    {
        $twins = $this->sameChild((string) $data['first_name'], $data['last_name'] ?? null, (string) $data['dob']);

        if ($twins !== []) {
            throw new ProblemException('possible-duplicate', 409, ['numbers' => implode(', ', $twins)]);
        }
    }

    /** @return list<string> admission numbers of students with the same name and date of birth */
    public function sameChild(string $firstName, ?string $lastName, string $dob): array
    {
        return array_values(Student::query()->whereDate('dob', $dob)->where('first_name', trim($firstName))
            ->where(static fn ($q) => $lastName === null || trim($lastName) === '' ? $q->whereNull('last_name') : $q->where('last_name', trim($lastName)))
            ->orderBy('id')->limit(5)->pluck('admission_number')->all());
    }
}
