<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SetClassSubjectsRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $school = app(TenantContext::class)->idOrFail();

        return [
            'subjects' => ['present', 'array', 'max:100'],
            'subjects.*.subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')->where('school_id', $school)],
            'subjects.*.stream_id' => ['nullable', 'integer', Rule::exists('streams', 'id')->where('school_id', $school)],
            'subjects.*.is_compulsory' => ['required', 'boolean'],
        ];
    }
}
