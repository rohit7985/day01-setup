<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Students\Models\ConsentRecord;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Students\Models\StudentGuardian;
use Illuminate\Http\Request;

/**
 * The full record, for office staff and the child's own teachers.
 *
 * @mixin Student
 */
class StudentResource extends StudentListResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'first_name' => $this->first_name,
            'middle_name' => $this->middle_name,
            'last_name' => $this->last_name,
            'dob' => $this->dob->toDateString(),
            'gender' => $this->gender,
            'blood_group' => $this->blood_group,
            'mobile' => $this->mobile,
            'email' => $this->email,
            'address_line1' => $this->address_line1,
            'address_line2' => $this->address_line2,
            'city' => $this->city,
            'state' => $this->state,
            'pin_code' => $this->pin_code,
            'previous_school_name' => $this->previous_school_name,
            'admitted_on' => $this->admitted_on->toDateString(),
            'left_on' => $this->left_on?->toDateString(),
            'leaving_reason' => $this->leaving_reason,
            'guardians' => $this->guardians->map(static function ($guardian): array {
                /** @var StudentGuardian $link */
                $link = $guardian->getRelation('pivot');

                return [
                    'id' => $guardian->id, 'name' => $guardian->name, 'mobile' => $guardian->mobile, 'email' => $guardian->email,
                    'relation' => $link->relation, 'is_primary' => $link->is_primary, 'is_emergency_contact' => $link->is_emergency_contact,
                ];
            })->values()->all(),
            'siblings' => $this->guardians->flatMap(static fn ($guardian) => $guardian->students)->where('id', '!=', $this->id)->unique('id')
                ->map(static fn (Student $other): array => ['id' => $other->id, 'name' => $other->name(), 'admission_number' => $other->admission_number])->values()->all(),
            'consents' => $this->consents->map(static fn (ConsentRecord $row): array => [
                'purpose' => $row->purpose, 'notice_version' => $row->notice_version, 'guardian' => $row->guardian->name,
                'granted_at' => $row->granted_at->toIso8601String(), 'withdrawn_at' => $row->withdrawn_at?->toIso8601String(),
            ])->values()->all(),
            'enrollments' => $this->enrollments->map(static fn (StudentEnrollment $row): array => [
                'id' => $row->id, 'session' => $row->academicSession->name, 'session_status' => $row->academicSession->status, 'class' => $row->schoolClass->name,
                'section' => $row->section->name, 'section_id' => $row->section_id, 'roll_no' => $row->roll_no, 'entry_type' => $row->entry_type,
                'starts_on' => $row->starts_on->toDateString(), 'ends_on' => $row->ends_on?->toDateString(),
            ])->values()->all(),
        ];
    }

    /** @return list<string> */
    public static function relations(): array
    {
        return ['currentEnrollment.schoolClass', 'currentEnrollment.section', 'guardians.students', 'consents.guardian', 'enrollments.academicSession', 'enrollments.schoolClass', 'enrollments.section'];
    }
}
