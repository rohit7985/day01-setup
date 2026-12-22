<?php

declare(strict_types=1);

namespace App\Http\Requests\School;

use App\Domain\Tenancy\Models\School;
use App\Rules\PhoneNumber;
use Illuminate\Validation\Rule;

/** Profile fields shared by onboarding (platform) and the school's own profile form. */
final class SchoolProfileRules
{
    /** @return array<string, mixed> */
    public static function rules(?int $schoolId = null): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'name_hi' => ['sometimes', 'nullable', 'string', 'max:255'],
            'board' => ['sometimes', 'nullable', Rule::in(School::BOARDS)],
            // Not unique across tenants: an "already used" error would reveal another school's data.
            'udise_code' => ['sometimes', 'nullable', 'digits:11'],
            'affiliation_no' => ['sometimes', 'nullable', 'string', 'max:64'],
            'registration_no' => ['sometimes', 'nullable', 'string', 'max:64'],
            'address_line1' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address_line2' => ['sometimes', 'nullable', 'string', 'max:255'],
            'city' => ['sometimes', 'nullable', 'string', 'max:100'],
            'district' => ['sometimes', 'nullable', 'string', 'max:100'],
            'state' => ['sometimes', 'nullable', 'string', 'max:100'],
            'pin_code' => ['sometimes', 'nullable', 'regex:/^[1-9]\d{5}$/'],
            'contact_email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'contact_phone' => ['sometimes', 'nullable', new PhoneNumber],
            'website' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'principal_name' => ['sometimes', 'nullable', 'string', 'max:125'],
            'principal_phone' => ['sometimes', 'nullable', new PhoneNumber],
            'established_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }
}
