<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Domain\Identity\Support\PermissionCatalogue;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class SaveRoleRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $needed = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'display_name' => [$needed, 'required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:500'],
            // A role without permissions is refused (§7.1); platform permissions are not on this list.
            'permissions' => [$needed, 'required', 'array', 'min:1'],
            'permissions.*' => ['string', 'distinct', Rule::in(PermissionCatalogue::school())],
        ];
    }
}
