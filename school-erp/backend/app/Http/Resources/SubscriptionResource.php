<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Tenancy\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Subscription */
class SubscriptionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'school_id' => $this->school_id,
            'school' => $this->whenLoaded('school', fn (): array => ['name' => $this->school->name, 'code' => $this->school->code]),
            'status' => $this->effectiveStatus(),
            'writable' => $this->isWritable(),
            'billing_cycle' => $this->billing_cycle,
            'price' => $this->price,
            'started_at' => $this->started_at?->toIso8601ZuluString(),
            'trial_ends_at' => $this->trial_ends_at?->toIso8601ZuluString(),
            'current_period_end' => $this->current_period_end?->toIso8601ZuluString(),
            'grace_ends_at' => $this->grace_ends_at?->toIso8601ZuluString(),
            'plan' => new PlanResource($this->plan),
        ];
    }
}
