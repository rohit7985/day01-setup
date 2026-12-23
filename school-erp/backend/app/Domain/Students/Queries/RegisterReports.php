<?php

declare(strict_types=1);

namespace App\Domain\Students\Queries;

use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Builder;

/** Strength, and the registers of who joined and who left (FR-RPT-2). */
final class RegisterReports
{
    /** @return list<array<string, mixed>> one row per section */
    public function strength(int $sessionId): array
    {
        $counts = StudentEnrollment::query()->where('student_enrollments.academic_session_id', $sessionId)->whereNull('ends_on')
            ->join('students', 'students.id', '=', 'student_enrollments.student_id')->selectRaw('section_id, gender, count(*) as total')->groupBy('section_id', 'gender')->toBase()->get()->groupBy('section_id');

        return array_values(Section::query()->whereHas('schoolClass', static fn (Builder $q) => $q->where('academic_session_id', $sessionId))->with('schoolClass')->get()
            ->sortBy([['schoolClass.numeric_level', 'asc'], ['name', 'asc']])->map(static function (Section $section) use ($counts): array {
                $by = ($counts[$section->id] ?? collect())->pluck('total', 'gender')->map(static fn ($n): int => (int) $n);

                return [
                    'section_id' => $section->id, 'class' => $section->schoolClass->name, 'section' => $section->name, 'boys' => $by['male'] ?? 0, 'girls' => $by['female'] ?? 0,
                    'others' => $by->except(['male', 'female'])->sum(), 'total' => $by->sum(), 'capacity' => $section->capacity,
                ];
            })->all());
    }

    /** @return Builder<Student> */
    public function register(string $kind, ?string $from, ?string $to): Builder
    {
        $column = $kind === 'left' ? 'left_on' : 'admitted_on';

        return Student::query()->whereNotNull($column)->when($from, static fn (Builder $q) => $q->whereDate($column, '>=', $from))
            ->when($to, static fn (Builder $q) => $q->whereDate($column, '<=', $to))->with(['guardians', 'enrollments.schoolClass', 'enrollments.section']);
    }
}
