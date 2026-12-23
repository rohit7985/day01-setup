<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class ImportRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'academic_session_id' => ['required', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', app(TenantContext::class)->idOrFail())->whereNot('status', 'closed')],
            'file' => ['required', 'file', 'extensions:xlsx,csv', 'max:2048'],
        ];
    }
}
