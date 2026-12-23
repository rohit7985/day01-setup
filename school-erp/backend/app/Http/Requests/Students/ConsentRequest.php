<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Domain\Students\Models\ConsentRecord;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class ConsentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'guardian_id' => ['required', 'integer'],
            'purposes' => ['present', 'array'],
            'purposes.*' => ['string', 'distinct', Rule::in(ConsentRecord::PURPOSES)],
        ];
    }
}
