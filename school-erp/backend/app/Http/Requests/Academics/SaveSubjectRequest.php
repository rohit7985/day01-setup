<?php

declare(strict_types=1);

namespace App\Http\Requests\Academics;

use App\Http\Requests\StrictRequest;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\Rule;

class SaveSubjectRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needed = $this->isMethod('post') ? 'required' : 'sometimes';
        $unique = fn (string $column) => Rule::unique('subjects', $column)->where('school_id', app(TenantContext::class)->idOrFail())->ignore($this->route('subject'));

        return [
            'name' => [$needed, 'required', 'string', 'max:64', $unique('name')],
            'name_hi' => ['nullable', 'string', 'max:64'],
            'code' => ['nullable', 'string', 'max:16', $unique('code')],
            'group_name' => ['nullable', 'string', 'max:64'],
        ];
    }
}
