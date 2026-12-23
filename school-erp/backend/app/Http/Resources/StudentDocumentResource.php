<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Students\Models\StudentDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentDocument */
class StudentDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'requirement_id' => $this->requirement_id, 'mime' => $this->mime, 'size_bytes' => $this->size_bytes,
            'verified_at' => $this->verified_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
