<?php

declare(strict_types=1);

namespace App\Domain\Admissions\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Section;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionEnquiry;
use App\Domain\Admissions\Models\AdmissionEvent;
use App\Domain\Admissions\Models\DocumentRequirement;
use App\Domain\Students\Actions\AdmitStudent;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentDocument;
use App\Domain\Tenancy\Actions\NextNumber;
use App\Domain\Tenancy\Queries\SchoolSettings;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** Enquiry to enrolment (W3). Every step is checked against AdmissionApplication::NEXT and recorded. */
final class ManageAdmission
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly NextNumber $next,
        private readonly SchoolSettings $settings,
        private readonly AdmitStudent $admit,
    ) {}

    /** @param array<string, mixed> $data */
    public function saveEnquiry(AdmissionEnquiry $enquiry, array $data): AdmissionEnquiry
    {
        if ($enquiry->exists && $enquiry->status === 'converted') {
            throw ProblemException::conflict('enquiry-converted');
        }

        $enquiry->fill($data);
        $enquiry->load('academicSession');

        if ($enquiry->exists) {
            $this->audit->saveWithAudit($enquiry, 'enquiry.updated');
        } else {
            $enquiry->save();
            $this->audit->record('enquiry.created', $enquiry, after: ['class_level' => $enquiry->class_level, 'source' => $enquiry->source]);
        }

        return $enquiry;
    }

    /** @param array<string, mixed> $data */
    public function apply(array $data, int $actorId, ?AdmissionEnquiry $enquiry = null): AdmissionApplication
    {
        return DB::transaction(function () use ($data, $actorId, $enquiry): AdmissionApplication {
            $session = AcademicSession::query()->findOrFail($data['academic_session_id']);
            $session->assertOpen();

            // A second application for the same enquiry is fine: another class, or a new try after a refusal.
            if ($enquiry !== null && $enquiry->status !== 'converted') {
                $enquiry->status = 'converted';
                $this->audit->saveWithAudit($enquiry, 'enquiry.converted');
            }

            $application = AdmissionApplication::query()->create($data + [
                'enquiry_id' => $enquiry?->id, 'created_by' => $actorId,
                'application_no' => ($this->next)('application', (string) $session->start_date->year, 'APP-',
                    static fn (string $number): bool => AdmissionApplication::query()->where('application_no', $number)->exists()),
            ]);
            $this->event($application, null, 'draft', null, $actorId);
            $this->audit->record('application.created', $application, after: ['application_no' => $application->application_no]);

            return $application;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(AdmissionApplication $application, array $data): AdmissionApplication
    {
        return DB::transaction(function () use ($application, $data): AdmissionApplication {
            $application = $this->lock($application);

            if (! in_array($application->status, AdmissionApplication::EDITABLE, true)) {
                throw ProblemException::conflict('application-decided');
            }

            $application->fill($data);

            // Its papers were checked for this class; another class may ask for others.
            if ($application->isDirty(['class_level', 'academic_session_id']) && ! in_array($application->status, ['draft', 'submitted'], true)) {
                throw ProblemException::field('class_level', 'application_class_fixed');
            }

            $this->audit->saveWithAudit($application, 'application.updated');

            return $application;
        });
    }

    public function move(AdmissionApplication $application, string $to, int $actorId, ?string $remarks = null): AdmissionApplication
    {
        return DB::transaction(function () use ($application, $to, $actorId, $remarks): AdmissionApplication {
            $application = $this->lock($application);
            $this->assertCanMove($application, $to);

            if ($to === 'verified') {
                $this->assertPapersChecked($application);
            }

            $this->advance($application, $to, $actorId, $remarks);

            return $application;
        });
    }

    /** @param array{section_id: int, roll_no?: int|null, admission_number?: string|null, consents?: list<string>} $place */
    public function enrol(AdmissionApplication $application, array $place, int $actorId, bool $allowDuplicate): Student
    {
        return DB::transaction(function () use ($application, $place, $actorId, $allowDuplicate): Student {
            $application = $this->lock($application);
            $this->assertCanMove($application, 'enrolled');
            $section = Section::query()->with('schoolClass')->findOrFail($place['section_id']);

            if ($section->schoolClass->academic_session_id !== $application->academic_session_id || $section->schoolClass->numeric_level !== $application->class_level) {
                throw ProblemException::field('section_id', 'section_not_applied_for');
            }

            $student = ($this->admit)(Arr::only($application->getAttributes(), [
                'first_name', 'middle_name', 'last_name', 'dob', 'gender', 'address_line1', 'address_line2', 'city', 'state', 'pin_code', 'previous_school_name',
            ]) + $place + ['guardians' => [[
                'name' => $application->guardian_name, 'mobile' => $application->mobile, 'email' => $application->email, 'relation' => $application->guardian_relation,
            ]]], $actorId, $allowDuplicate);

            StudentDocument::query()->where('application_id', $application->id)->update(['student_id' => $student->id]);
            $application->student_id = $student->id;
            $this->advance($application, 'enrolled', $actorId, null);

            return $student;
        });
    }

    private function lock(AdmissionApplication $application): AdmissionApplication
    {
        return AdmissionApplication::query()->lockForUpdate()->findOrFail($application->id);
    }

    /** @return list<string> what may happen next */
    public function steps(AdmissionApplication $application): array
    {
        $allowed = AdmissionApplication::NEXT[$application->status];

        // The school decides whether a test or interview comes before the decision.
        if ($this->settings->all()['admissions.assessment'] === true) {
            $allowed = $application->status === 'verified' ? array_diff($allowed, ['approved']) : $allowed;
        } else {
            $allowed = array_diff($allowed, ['assessed']);
        }

        return array_values($allowed);
    }

    private function assertCanMove(AdmissionApplication $application, string $to): void
    {
        if (! in_array($to, $this->steps($application), true)) {
            throw ProblemException::conflict('application-step');
        }
    }

    private function assertPapersChecked(AdmissionApplication $application): void
    {
        $checked = $application->documents()->whereNotNull('verified_at')->pluck('requirement_id')->all();
        $missing = DocumentRequirement::forLevel($application->class_level)->where('is_mandatory', true)->whereNotIn('id', array_filter($checked))->pluck('name')->all();

        if ($missing !== []) {
            throw new ProblemException('documents-missing', 409, ['names' => implode(', ', $missing)]);
        }
    }

    private function advance(AdmissionApplication $application, string $to, int $actorId, ?string $remarks): void
    {
        $from = $application->status;
        $application->status = $to;

        if (in_array($to, ['approved', 'rejected'], true)) {
            $application->forceFill(['decided_by' => $actorId, 'decided_at' => now(), 'decision_reason' => $remarks]);
        }

        $application->save();
        $this->event($application, $from, $to, $remarks, $actorId);
        $this->audit->record('application.'.$to, $application, ['status' => $from], ['status' => $to]);
    }

    private function event(AdmissionApplication $application, ?string $from, string $to, ?string $remarks, int $actorId): void
    {
        AdmissionEvent::query()->create(['application_id' => $application->id, 'from_status' => $from, 'to_status' => $to, 'remarks' => $remarks, 'actor_user_id' => $actorId, 'created_at' => now()]);
    }
}
