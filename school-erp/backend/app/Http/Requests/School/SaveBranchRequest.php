<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveBranchRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $needed = $creating ? 'required' : 'sometimes';
        $unique = Rule::unique('school_branches', 'code')
            ->where('school_id', app(TenantContext::class)->idOrFail())
            ->ignore($this->route('branch'));

        return [
            'name' => [$needed, 'required', 'string', 'max:255'],
            'code' => [$needed, 'required', 'string', 'max:16', 'regex:/^[A-Z0-9-]+$/', $unique],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pin_code' => ['nullable', 'regex:/^[1-9]\d{5}$/'],
            'udise_code' => ['nullable', 'digits:11'],
            ...($creating ? [] : ['status' => ['sometimes', Rule::in(['active', 'inactive'])]]),
        ];
    }
}
