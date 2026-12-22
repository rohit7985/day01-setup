<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Platform\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AuditLog */
class AuditLogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'actor_type' => $this->actor_type,
            'actor' => $this->actor === null ? null : ['id' => $this->actor->id, 'name' => $this->actor->name],
            'school_id' => $this->school_id,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'before' => $this->before_json,
            'after' => $this->after_json,
            'ip_address' => $this->ip_address,
            'correlation_id' => $this->correlation_id,
            'created_at' => $this->created_at->toIso8601ZuluString(),
        ];
    }
}
