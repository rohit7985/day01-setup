<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Actions\PromoteStudents;
use Illuminate\Validation\Rule;

class PromoteRequest extends ProposePromotionRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return parent::rules() + [
            'rows' => ['required', 'array', 'list', 'max:500'],
            'rows.*' => ['required', 'array:enrollment_id,action,section_id'],
            'rows.*.enrollment_id' => ['required', 'integer', 'distinct'],
            'rows.*.action' => ['required', Rule::in(PromoteStudents::ACTIONS)],
            'rows.*.section_id' => ['nullable', 'integer'],
        ];
    }
}
