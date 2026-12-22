<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Platform\Models\SupportTicket;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SupportTicket */
class TicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'body' => $this->body,
            'severity' => $this->severity,
            'status' => $this->status,
            'resolution_note' => $this->resolution_note,
            'raised_by' => $this->whenLoaded('raisedBy', fn (): string => $this->raisedBy->name),
            'school' => $this->whenLoaded('school', fn (): array => ['id' => $this->school->id, 'name' => $this->school->name]),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'resolved_at' => $this->resolved_at?->toIso8601ZuluString(),
        ];
    }
}
