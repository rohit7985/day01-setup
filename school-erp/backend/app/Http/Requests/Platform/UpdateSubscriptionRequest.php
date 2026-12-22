<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Domain\Tenancy\Models\Subscription;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class UpdateSubscriptionRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan_id' => ['sometimes', 'integer', 'exists:subscription_plans,id'],
            'status' => ['sometimes', Rule::in(Subscription::STATUSES)],
            'billing_cycle' => ['sometimes', 'in:monthly,annual'],
            'price' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'trial_ends_at' => ['sometimes', 'nullable', 'date'],
            'current_period_end' => ['sometimes', 'nullable', 'date', 'required_if:status,active'],
        ];
    }
}
