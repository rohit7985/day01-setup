<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Platform\Models\SupportAccessGrant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportAccessGrant */
class SupportGrantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school' => ['id' => $this->school->id, 'name' => $this->school->name],
            'granted_to' => $this->grantee->name,
            'permissions' => $this->permissions,
            'justification' => $this->justification,
            'usable' => $this->revoked_at === null && $this->expires_at->isFuture(),
            'expires_at' => $this->expires_at->toIso8601ZuluString(),
            'revoked_at' => $this->revoked_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
