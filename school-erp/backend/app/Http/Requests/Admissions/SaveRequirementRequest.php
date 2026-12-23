<?php

declare(strict_types=1);

namespace App\Http\Requests\Admissions;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveRequirementRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needed = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$needed, 'required', 'string', 'max:100', Rule::unique('admission_document_requirements', 'name')
                ->where('school_id', app(TenantContext::class)->idOrFail())->ignore($this->route('documentRequirement'))],
            'from_level' => [$needed, 'required', 'integer', 'between:1,12'],
            'to_level' => ['required_with:from_level', 'integer', 'between:1,12', 'gte:from_level'],
            'is_mandatory' => [$needed, 'required', 'boolean'],
        ];
    }
}
