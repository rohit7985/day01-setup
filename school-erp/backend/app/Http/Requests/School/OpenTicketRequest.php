<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Domain\Platform\Models\SupportTicket;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class OpenTicketRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'severity' => ['sometimes', Rule::in(SupportTicket::SEVERITIES)],
        ];
    }
}
