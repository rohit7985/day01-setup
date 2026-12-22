<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Domain\Tenancy\Support\ModuleCatalogue;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class UpdatePlanRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'limits' => ['sometimes', 'array:'.implode(',', ModuleCatalogue::LIMITS)],
            'limits.*' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'price_monthly' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'price_annual' => ['sometimes', 'nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'trial_days' => ['sometimes', 'integer', 'between:0,365'],
            'grace_days' => ['sometimes', 'integer', 'between:0,180'],
            'is_active' => ['sometimes', 'boolean'],
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['string', 'distinct', Rule::in(ModuleCatalogue::ENTERPRISE)],
        ];
    }
}
