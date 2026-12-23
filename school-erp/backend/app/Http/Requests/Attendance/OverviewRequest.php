<?php

declare(strict_types=1);

namespace App\Http\Requests\Attendance;

use App\Http\Requests\StrictRequest;

class OverviewRequest extends StrictRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['date' => ['nullable', 'date_format:Y-m-d']];
    }
}
