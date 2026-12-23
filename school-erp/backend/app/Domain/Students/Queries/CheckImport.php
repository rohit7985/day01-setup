<?php

declare(strict_types=1);

namespace App\Domain\Students\Queries;

use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Students\Support\StudentFields;
use App\Domain\Students\Support\StudentSheet;
use App\Support\Http\ProblemException;
use App\Support\Sheets;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Throwable;

/** Reads a student list and says, row by row, what is wrong. Changes nothing. */
final class CheckImport
{
    public const MAX_ROWS = 1000;

    public function __construct(private readonly TenantContext $tenant) {}

    /** @return list<array{line: int, name: string, data: array<string, mixed>, errors: list<string>}> */
    public function __invoke(string $path, bool $csv, int $sessionId): array
    {
        try {
            $rows = $this->rows($path, $csv);
        } catch (ProblemException $e) {
            throw $e;
        } catch (Throwable) {
            throw ProblemException::field('file', 'import_unreadable');
        }

        $sections = Section::query()->whereHas('schoolClass', static fn ($q) => $q->where('academic_session_id', $sessionId))->with('schoolClass')->get()
            ->keyBy(static fn (Section $s): string => self::key($s->schoolClass->name, $s->name));
        $places = StudentEnrollment::query()->where('academic_session_id', $sessionId)->get(['section_id', 'roll_no', 'ends_on']);
        $taken = $places->whereNotNull('roll_no')->mapWithKeys(static fn (StudentEnrollment $e): array => [$e->section_id.':'.$e->roll_no => true])->all();
        $filled = $places->whereNull('ends_on')->countBy('section_id')->all();
        $register = Student::query()->get(['admission_number', 'first_name', 'last_name', 'dob']);
        $numbers = $register->mapWithKeys(static fn (Student $s): array => [mb_strtolower($s->admission_number) => true])->all();
        $children = $register->mapWithKeys(static fn (Student $s): array => [self::child($s->first_name, $s->last_name, $s->dob->toDateString()) => true])->all();

        return array_map(function (int $line, array $row) use ($sections, &$taken, &$filled, &$numbers, &$children): array {
            $errors = $this->fieldErrors($row);
            $section = $sections[self::key((string) ($row['class'] ?? ''), (string) ($row['section'] ?? ''))] ?? null;

            if ($section === null && isset($row['class'], $row['section'])) {
                $errors[] = __('api.import.no_section', ['class' => $row['class'], 'section' => $row['section']]);
            }

            if ($section !== null && $section->capacity !== null && ($filled[$section->id] ?? 0) >= $section->capacity) {
                $errors[] = __('api.section_full', ['capacity' => $section->capacity]);
            }

            $roll = $section !== null && isset($row['roll_no']) ? $section->id.':'.(int) $row['roll_no'] : null;
            $number = isset($row['admission_number']) ? mb_strtolower((string) $row['admission_number']) : null;
            $child = self::child((string) ($row['first_name'] ?? ''), $row['last_name'] ?? null, (string) ($row['dob'] ?? ''));

            foreach ([[$roll, $taken, 'roll_taken'], [$number, $numbers, 'number_taken'], [$child, $children, 'child_twice']] as [$key, $known, $message]) {
                if ($key !== null && isset($known[$key])) {
                    $errors[] = __('api.import.'.$message);
                }
            }

            // Only a row that will be added takes up its number, place and seat.
            if ($errors === [] && $section !== null) {
                $children[$child] = true;
                $filled[$section->id] = ($filled[$section->id] ?? 0) + 1;
                $taken += $roll === null ? [] : [$roll => true];
                $numbers += $number === null ? [] : [$number => true];
            }

            return [
                'line' => $line, 'name' => trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? '')),
                'data' => $section === null ? [] : $this->toAdmission($row, $section), 'errors' => array_map(strval(...), $errors),
            ];
        }, array_keys($rows), $rows);
    }

    /** @return array<int, array<string, string|null>> by line number */
    private function rows(string $path, bool $csv): array
    {
        $map = null;
        $rows = [];

        foreach (Sheets::read($path, $csv) as $line => $cells) {
            if (implode('', $cells) === '') {
                continue;
            }

            if ($map === null) {
                $map = StudentSheet::map($cells);
                $missing = array_diff(StudentSheet::REQUIRED, $map);

                if ($missing !== []) {
                    throw ProblemException::field('file', 'import.missing_columns', ['columns' => implode(', ', array_map(static fn (string $f): string => StudentSheet::COLUMNS[$f], $missing))]);
                }

                continue;
            }

            $rows[$line] = StudentSheet::values($map, $cells);

            if (count($rows) > self::MAX_ROWS) {
                throw ProblemException::field('file', 'import.too_many_rows', ['max' => self::MAX_ROWS]);
            }
        }

        if ($rows === []) {
            throw ProblemException::field('file', 'import.empty');
        }

        return $rows;
    }

    /**
     * @param  array<string, string|null>  $row
     * @return list<string>
     */
    private function fieldErrors(array $row): array
    {
        $rules = StudentFields::child() + StudentFields::register() + StudentFields::guardian('guardian_') + [
            'class' => ['required'], 'section' => ['required'], 'roll_no' => ['nullable', 'integer', 'between:1,999'],
            'admitted_on' => ['nullable', 'date_format:Y-m-d', 'after:dob'],
            // The number's uniqueness is checked against the whole list at once, not with a query per row.
            'admission_number' => ['nullable', ...Collection::make(StudentFields::admissionNumber($this->tenant->idOrFail()))->filter(static fn ($rule) => is_string($rule))->all()],
        ];

        return Validator::make($row, $rules, [], array_map(mb_strtolower(...), StudentSheet::COLUMNS))->errors()->all();
    }

    /**
     * @param  array<string, string|null>  $row
     * @return array<string, mixed>
     */
    private function toAdmission(array $row, Section $section): array
    {
        return [
            ...array_diff_key($row, array_flip(['class', 'section', 'guardian_name', 'guardian_mobile', 'guardian_email', 'guardian_relation'])),
            'section_id' => $section->id, 'roll_no' => isset($row['roll_no']) ? (int) $row['roll_no'] : null,
            'guardians' => [['name' => $row['guardian_name'] ?? null, 'mobile' => $row['guardian_mobile'] ?? null, 'email' => $row['guardian_email'] ?? null, 'relation' => $row['guardian_relation'] ?? null]],
        ];
    }

    private static function key(string $class, string $section): string
    {
        // "6" and "Class 6" are the same class to the person typing the list.
        return (string) preg_replace('/^class\s+/', '', mb_strtolower(trim($class))).'|'.mb_strtolower(trim($section));
    }

    private static function child(string $first, ?string $last, string $dob): string
    {
        return mb_strtolower(trim($first).'|'.trim((string) $last)).'|'.$dob;
    }
}
