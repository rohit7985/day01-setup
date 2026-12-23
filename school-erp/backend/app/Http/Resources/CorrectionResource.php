<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Attendance\Models\AttendanceCorrection;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AttendanceCorrection */
class CorrectionResource extends JsonResource
{
    public const RELATIONS = ['enrollment.student', 'enrollment.section.schoolClass', 'requester', 'decider'];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            'id' => $this->id, 'student' => $this->enrollment->student->name(), 'student_id' => $this->enrollment->student_id,
            'class' => $this->enrollment->section->schoolClass->name.' '.$this->enrollment->section->name, 'date' => $this->date->toDateString(),
            'from_status' => $this->from_status, 'to_status' => $this->to_status, 'reason' => $this->reason, 'status' => $this->status,
            'requested_by' => $this->requester?->name, 'is_own' => $this->requested_by === $user?->id, 'created_at' => $this->created_at?->toIso8601String(),
            'decided_by' => $this->decider?->name, 'decided_at' => $this->decided_at?->toIso8601String(), 'decision_note' => $this->decision_note,
        ];
    }
}
