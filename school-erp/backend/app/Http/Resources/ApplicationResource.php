<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Admissions\Actions\ManageAdmission;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionEvent;
use App\Domain\Admissions\Models\DocumentRequirement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AdmissionApplication */
class ApplicationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'application_no' => $this->application_no, 'name' => $this->resource->name(), 'academic_session_id' => $this->academic_session_id,
            'session' => $this->academicSession->name, 'class_level' => $this->class_level, 'status' => $this->status, 'guardian_name' => $this->guardian_name, 'mobile' => $this->mobile,
            'created_at' => $this->created_at?->toIso8601String(),
            // The rest is for the page of one application.
            ...($this->relationLoaded('events') ? $this->details() : []),
        ];
    }

    /** @return array<string, mixed> */
    private function details(): array
    {
        return [
            'first_name' => $this->first_name, 'middle_name' => $this->middle_name, 'last_name' => $this->last_name, 'dob' => $this->dob->toDateString(), 'gender' => $this->gender,
            'guardian_relation' => $this->guardian_relation, 'email' => $this->email, 'address_line1' => $this->address_line1, 'address_line2' => $this->address_line2,
            'city' => $this->city, 'state' => $this->state, 'pin_code' => $this->pin_code, 'previous_school_name' => $this->previous_school_name,
            'next' => app(ManageAdmission::class)->steps($this->resource), 'decision_reason' => $this->decision_reason, 'student_id' => $this->student_id,
            'requirements' => DocumentRequirement::forLevel($this->class_level)->get()->map(static fn (DocumentRequirement $r): array => ['id' => $r->id, 'name' => $r->name, 'is_mandatory' => $r->is_mandatory])->all(),
            'documents' => StudentDocumentResource::collection($this->documents),
            'events' => $this->events->map(static fn (AdmissionEvent $e): array => [
                'from' => $e->from_status, 'to' => $e->to_status, 'remarks' => $e->remarks, 'by' => $e->actor?->name, 'at' => $e->created_at->toIso8601String(),
            ])->all(),
        ];
    }
}
