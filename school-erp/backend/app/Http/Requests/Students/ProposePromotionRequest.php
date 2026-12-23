<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class ProposePromotionRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $school = app(TenantContext::class)->idOrFail();

        return [
            'class_id' => ['required', 'integer', Rule::exists('classes', 'id')->where('school_id', $school)],
            'to_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', $school)],
        ];
    }
}
