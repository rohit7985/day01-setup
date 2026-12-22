<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Tenancy\Models\SubscriptionPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SubscriptionPlan */
class PlanResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'tier' => $this->tier,
            'limits' => $this->limits,
            'price_monthly' => $this->price_monthly,
            'price_annual' => $this->price_annual,
            'trial_days' => $this->trial_days,
            'grace_days' => $this->grace_days,
            'is_active' => $this->is_active,
            'modules' => $this->whenLoaded('modules', fn (): array => $this->enabledModules()),
        ];
    }
}
