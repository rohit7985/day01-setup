<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Admissions\Models\AdmissionEnquiry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AdmissionEnquiry */
class EnquiryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'academic_session_id' => $this->academic_session_id, 'session' => $this->academicSession->name, 'class_level' => $this->class_level, 'source' => $this->source,
            'child_name' => $this->child_name, 'dob' => $this->dob?->toDateString(), 'guardian_name' => $this->guardian_name, 'mobile' => $this->mobile, 'email' => $this->email,
            'notes' => $this->notes, 'follow_up_on' => $this->follow_up_on?->toDateString(), 'status' => $this->status, 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
