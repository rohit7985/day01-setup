<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Academics\Models\Section;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Section */
class SectionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'class_id' => $this->class_id,
            'name' => $this->name,
            'stream_id' => $this->stream_id,
            'capacity' => $this->capacity,
            'room' => $this->room,
            'stream' => $this->stream?->name,
            'teachers' => TeacherAssignmentResource::collection($this->teachers),
        ];
    }
}
