<?php

declare(strict_types=1);

namespace App\Http\Requests\Students;

use App\Http\Requests\StrictRequest;

class VerifyDocumentRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['verified' => ['required', 'boolean']];
    }
}
