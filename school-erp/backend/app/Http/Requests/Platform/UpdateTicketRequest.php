<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Domain\Platform\Models\SupportTicket;
use App\Http\Requests\StrictRequest;
use Illuminate\Validation\Rule;

class UpdateTicketRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['sometimes', Rule::in(SupportTicket::STATUSES)],
            'severity' => ['sometimes', Rule::in(SupportTicket::SEVERITIES)],
            'resolution_note' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}
