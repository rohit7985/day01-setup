<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Students\Models\Student;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What anyone who may look up students sees: enough to find the child and call home.
 *
 * @mixin Student
 */
class StudentListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $place = $this->currentEnrollment;
        $guardian = $this->guardians->first();

        return [
            'id' => $this->id,
            'admission_number' => $this->admission_number,
            'name' => $this->resource->name(),
            'status' => $this->status,
            'class' => $place?->schoolClass->name,
            'section' => $place?->section->name,
            'section_id' => $place?->section_id,
            'roll_no' => $place?->roll_no,
            'has_photo' => $this->photo_path !== null,
            'guardian' => $guardian === null ? null : ['name' => $guardian->name, 'mobile' => $guardian->mobile],
        ];
    }
}
