<?php

declare(strict_types=1);

namespace App\Domain\Students\Support;

use App\Domain\Students\Models\Student;
use DateTimeImmutable;

/** The one column layout used by the blank sheet, the export and the import, so an exported file can be imported again. */
final class StudentSheet
{
    /** @var array<string, string> field => heading */
    public const COLUMNS = [
        'admission_number' => 'Admission number', 'first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name',
        'dob' => 'Date of birth', 'gender' => 'Gender', 'class' => 'Class', 'section' => 'Section', 'roll_no' => 'Roll number', 'admitted_on' => 'Admission date',
        'guardian_name' => 'Guardian name', 'guardian_relation' => 'Relation', 'guardian_mobile' => 'Guardian mobile', 'guardian_email' => 'Guardian email',
        'mobile' => 'Student mobile', 'email' => 'Student email', 'blood_group' => 'Blood group', 'address_line1' => 'Address', 'address_line2' => 'Address line 2',
        'city' => 'City', 'state' => 'State', 'pin_code' => 'PIN code', 'previous_school_name' => 'Previous school',
    ];

    public const REQUIRED = ['first_name', 'dob', 'gender', 'class', 'section', 'guardian_name', 'guardian_relation', 'guardian_mobile'];

    private const GENDER = ['m' => 'male', 'boy' => 'male', 'f' => 'female', 'girl' => 'female'];

    /** @return list<string|int|null> */
    public static function row(Student $student): array
    {
        $place = $student->currentEnrollment;
        $guardian = $student->guardians->first();
        $values = [
            'class' => $place?->schoolClass->name, 'section' => $place?->section->name, 'roll_no' => $place?->roll_no,
            'guardian_name' => $guardian?->name, 'guardian_relation' => $guardian?->getRelation('pivot')->relation,
            'guardian_mobile' => $guardian?->mobile, 'guardian_email' => $guardian?->email,
            'dob' => $student->dob->toDateString(), 'admitted_on' => $student->admitted_on->toDateString(),
        ];

        return array_map(static fn (string $field) => $values[$field] ?? $student->getAttributes()[$field] ?? null, array_keys(self::COLUMNS));
    }

    /**
     * @param  list<string>  $headings
     * @return array<int, string> column position => field
     */
    public static function map(array $headings): array
    {
        $known = array_map(mb_strtolower(...), self::COLUMNS);
        $map = [];

        foreach ($headings as $index => $heading) {
            $field = array_search(mb_strtolower(trim($heading, " *\u{FEFF}")), $known, true);

            if ($field !== false && ! in_array($field, $map, true)) {
                $map[$index] = $field;
            }
        }

        return $map;
    }

    /**
     * @param  array<int, string>  $map
     * @param  list<string>  $cells
     * @return array<string, string|null>
     */
    public static function values(array $map, array $cells): array
    {
        $row = [];

        foreach ($map as $index => $field) {
            $value = $cells[$index] ?? '';
            $row[$field] = $value === '' ? null : match ($field) {
                'dob', 'admitted_on' => self::date($value),
                'gender' => self::GENDER[mb_strtolower($value)] ?? mb_strtolower($value),
                'guardian_relation' => mb_strtolower($value),
                'blood_group' => strtoupper($value),
                'mobile', 'guardian_mobile' => (string) preg_replace('/[\s-]+/', '', $value),
                default => $value,
            };
        }

        return $row;
    }

    /** Indian dates (31/12/2015, 31-12-2015) and 2015-12-31. Anything else is left as typed, and refused later. */
    private static function date(string $value): string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
            // Compared back, because 31/02 would otherwise quietly become 3 March.
            $date = DateTimeImmutable::createFromFormat('!'.$format, $value);

            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }
}
