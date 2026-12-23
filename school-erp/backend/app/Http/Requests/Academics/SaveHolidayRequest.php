<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Domain\Academics\Models\Holiday;
use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveHolidayRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('holidays', 'name')->where('school_id', app(TenantContext::class)->idOrFail())
                ->where('starts_on', $this->string('starts_on')->toString())->ignore($this->route('holiday'))],
            'name_hi' => ['nullable', 'string', 'max:100'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'type' => ['required', Rule::in(Holiday::TYPES)],
        ];
    }
}
