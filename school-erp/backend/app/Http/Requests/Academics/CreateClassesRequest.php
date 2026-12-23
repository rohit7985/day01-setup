<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class CreateClassesRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', app(TenantContext::class)->idOrFail())],
            'levels' => ['required', 'array', 'min:1', 'max:12'],
            'levels.*' => ['integer', 'distinct', 'between:1,12'],
            'sections' => ['required', 'array', 'min:1', 'max:20'],
            'sections.*' => ['string', 'distinct:ignore_case', 'max:16'],
        ];
    }
}
