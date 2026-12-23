<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class MonthRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'section_id' => ['required', 'integer', Rule::exists('sections', 'id')->where('school_id', app(TenantContext::class)->idOrFail())],
            'month' => ['required', 'date_format:Y-m'],
        ];
    }
}
