<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Http\Requests\School\SchoolProfileRules;
use App\Http\Requests\StrictRequest;
use App\Rules\PhoneNumber;
use Illuminate\Validation\Rule;

class OnboardSchoolRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...SchoolProfileRules::rules(),
            'name' => ['required', 'string', 'max:255'],
            'plan_id' => ['required', 'integer', Rule::exists('subscription_plans', 'id')->where('is_active', true)],
            'billing_cycle' => ['required', 'in:monthly,annual'],
            'owner' => ['required', 'array:name,email,phone'],
            'owner.name' => ['required', 'string', 'max:125'],
            'owner.email' => ['required', 'string', 'email', 'max:190'],
            'owner.phone' => ['nullable', new PhoneNumber],
        ];
    }
}
