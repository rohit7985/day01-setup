<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Academics\Models\ClassSubject;
use App\Domain\Academics\Models\SchoolClass;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SchoolClass */
class SchoolClassResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'academic_session_id' => $this->academic_session_id,
            'name' => $this->name,
            'numeric_level' => $this->numeric_level,
            'session_status' => $this->academicSession->status,
            'sections' => SectionResource::collection($this->sections),
            'subjects' => $this->classSubjects->map(static fn (ClassSubject $row): array => [
                'subject_id' => $row->subject_id, 'name' => $row->subject->name, 'stream_id' => $row->stream_id, 'is_compulsory' => $row->is_compulsory,
            ])->values()->all(),
        ];
    }
}
