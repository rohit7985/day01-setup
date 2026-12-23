<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveSessionRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $needed = $creating ? 'required' : 'sometimes';
        $school = app(TenantContext::class)->idOrFail();

        return [
            'name' => [$needed, 'required', 'string', 'max:32', Rule::unique('academic_sessions', 'name')->where('school_id', $school)->ignore($this->route('academicSession'))],
            'start_date' => [$needed, 'required', 'date_format:Y-m-d'],
            'end_date' => [$needed, 'required', 'date_format:Y-m-d', ...($creating ? ['after:start_date'] : [])],
            ...($creating ? ['copy_from' => ['nullable', 'integer', Rule::exists('academic_sessions', 'id')->where('school_id', $school)]] : []),
        ];
    }
}
