<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Academics\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subject */
class SubjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_hi' => $this->name_hi,
            'code' => $this->code,
            'group_name' => $this->group_name,
        ];
    }
}
