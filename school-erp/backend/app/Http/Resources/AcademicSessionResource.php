<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Academics\Models\AcademicSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AcademicSession */
class AcademicSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'status' => $this->status,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'classes_count' => (int) ($this->classes_count ?? 0),
        ];
    }
}
