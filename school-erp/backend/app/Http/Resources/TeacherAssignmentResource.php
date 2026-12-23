<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Academics\Models\TeacherAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TeacherAssignment */
class TeacherAssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'subject_id' => $this->subject_id,
            'name' => $this->user->name,
            'subject' => $this->subject?->name,
            'from_date' => $this->from_date->toDateString(),
        ];
    }
}
