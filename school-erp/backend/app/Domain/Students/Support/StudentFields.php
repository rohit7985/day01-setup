<?php

declare(strict_types=1);

namespace App\Domain\Students\Support;

use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Models\Student;
use App\Rules\PhoneNumber;
use Illuminate\Validation\Rule;

/** The same checks for a typed form, an application and an Excel row. */
final class StudentFields
{
    /** @return array<string, mixed> */
    public static function child(bool $creating = true): array
    {
        $needed = $creating ? 'required' : 'sometimes';
        $today = now(config('erp.timezone'))->toDateString();

        return [
            'first_name' => [$needed, 'required', 'string', 'max:100'],
            'middle_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'dob' => [$needed, 'required', 'date_format:Y-m-d', 'before:'.$today, 'after:'.now()->subYears(40)->toDateString()],
            'gender' => [$needed, 'required', Rule::in(Student::GENDERS)],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'pin_code' => ['nullable', 'regex:/^[1-9][0-9]{5}$/'],
            'previous_school_name' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, mixed> what is kept only for a student on the register */
    public static function register(): array
    {
        return [
            'blood_group' => ['nullable', Rule::in(Student::BLOOD_GROUPS)],
            'mobile' => ['nullable', new PhoneNumber],
            'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }

    /** @return array<string, mixed> */
    public static function guardian(string $prefix = '', bool $creating = true): array
    {
        $needed = $creating ? 'required' : 'sometimes';

        return [
            $prefix.'name' => [$needed, 'required', 'string', 'max:255'],
            $prefix.'mobile' => [$needed, 'required', new PhoneNumber],
            $prefix.'email' => ['nullable', 'string', 'email:rfc', 'max:255'],
            $prefix.'relation' => [$needed, 'required', Rule::in(Guardian::RELATIONS)],
        ];
    }

    /** @return array<int, mixed> */
    public static function admissionNumber(int $schoolId, ?int $ignore = null): array
    {
        return ['string', 'max:32', 'regex:/^[A-Za-z0-9][A-Za-z0-9\/._-]*$/', Rule::unique('students', 'admission_number')->where('school_id', $schoolId)->ignore($ignore)];
    }
}
