<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Identity\Models\SchoolMembership;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SchoolMembership */
class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'phone' => $this->user->phone,
            'status' => $this->status,
            'mfa_enabled' => $this->user->mfa_enabled,
            'last_login_at' => $this->user->last_login_at?->toIso8601ZuluString(),
            'joined_at' => $this->joined_at?->toIso8601ZuluString(),
            'roles' => RoleResource::collection($this->whenLoaded('schoolRoles')),
        ];
    }
}
