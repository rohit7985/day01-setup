<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Domain\Identity\Support\PermissionCatalogue;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class GrantSupportRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            // For this route school_id is data, not a tenant selector: the platform console has no active school.
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['string', 'distinct', Rule::in(PermissionCatalogue::SUPPORT_GRANTABLE)],
            'justification' => ['required', 'string', 'min:10', 'max:500'],
            'ttl_minutes' => ['required', 'integer', 'between:5,'.config('erp.support_grant_max_minutes')],
        ];
    }
}
