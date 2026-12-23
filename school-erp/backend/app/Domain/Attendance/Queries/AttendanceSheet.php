<?php

declare(strict_types=1);

namespace App\Domain\Attendance\Queries;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Queries\SchoolCalendar;
use App\Domain\Attendance\Models\StudentAttendance;
use App\Domain\Students\Models\StudentEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Reads attendance for one section: a day to mark, or a month to look back on. */
final class AttendanceSheet
{
    public function __construct(private readonly AttendanceRules $rules, private readonly SchoolCalendar $calendar) {}

    /** @return Collection<int, StudentEnrollment> everyone who was in the section on that day, by roll number */
    public function students(Section $section, CarbonImmutable $from, ?CarbonImmutable $to = null): Collection
    {
        return StudentEnrollment::query()->where('section_id', $section->id)->whereDate('starts_on', '<=', $to ?? $from)
            ->where(static fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->with('student')->get()->sortBy([static fn (StudentEnrollment $a, StudentEnrollment $b): int => [$a->roll_no ?? 9999, $a->student->name()] <=> [$b->roll_no ?? 9999, $b->student->name()]])->values()->toBase();
    }

    /** @return array<string, mixed> */
    public function day(Section $section, CarbonImmutable $day): array
    {
        $students = $this->students($section, $day);
        $marks = StudentAttendance::query()->whereIn('enrollment_id', $students->pluck('id'))->whereDate('date', $day)->pluck('status', 'enrollment_id');

        return [
            'section_id' => $section->id, 'date' => $day->toDateString(), 'state' => $this->rules->state($section->schoolClass->academicSession, $day),
            'marked' => $marks->isNotEmpty(),
            'students' => $students->map(static fn (StudentEnrollment $row): array => [
                'enrollment_id' => $row->id, 'student_id' => $row->student_id, 'name' => $row->student->name(), 'roll_no' => $row->roll_no, 'status' => $marks[$row->id] ?? null,
            ])->all(),
        ];
    }

    /** @return array{days: list<string>, students: list<array<string, mixed>>} */
    public function month(Section $section, CarbonImmutable $month): array
    {
        $year = $section->schoolClass->academicSession;
        $from = $month->startOfMonth()->max($year->start_date);
        $to = $month->endOfMonth()->startOfDay()->min($year->end_date)->min(AttendanceRules::today());

        if ($from->gt($to)) {
            return ['days' => [], 'students' => []];
        }

        $students = $this->students($section, $from, $to);
        $marks = StudentAttendance::query()->whereIn('enrollment_id', $students->pluck('id'))->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->toBase()
            ->groupBy('enrollment_id')->map(static fn (Collection $rows) => $rows->mapWithKeys(static fn (StudentAttendance $row): array => [$row->date->toDateString() => $row->status]));
        // A day marked before it became a holiday still shows, so nothing recorded is hidden.
        $days = $marks->flatMap(static fn (Collection $row) => $row->keys())->merge($this->calendar->openDays($from, $to))->unique()->sort()->values()->all();

        return ['days' => $days, 'students' => array_values($students->map(function (StudentEnrollment $row) use ($marks): array {
            $own = $marks[$row->id] ?? collect();
            $counts = $own->countBy()->all();

            return [
                'student_id' => $row->student_id, 'name' => $row->student->name(), 'roll_no' => $row->roll_no,
                'marks' => (object) $own->all(), 'counts' => (object) $counts, 'percentage' => $this->rules->percentage($counts),
            ];
        })->all())];
    }

    /** @return array{months: list<array<string, mixed>>, percentage: float|null} one student's year, month by month */
    public function student(StudentEnrollment $enrollment): array
    {
        $rows = StudentAttendance::query()->where('enrollment_id', $enrollment->id)->orderBy('date')->get()->toBase();
        $months = $rows->groupBy(static fn (StudentAttendance $row): string => $row->date->format('Y-m'))
            ->map(fn (Collection $month, string $key): array => ['month' => $key, 'counts' => $month->countBy('status')->all(), 'percentage' => $this->rules->percentage($month->countBy('status')->all())]);

        return ['months' => array_values($months->all()), 'percentage' => $this->rules->percentage($rows->countBy('status')->all())];
    }

    /**
     * Every section of the running year with that day's numbers, for the overview and the dashboard.
     *
     * @param  list<int>|null  $only  section ids
     * @return array{state: string, sections: list<array<string, mixed>>}
     */
    public function overview(CarbonImmutable $day, ?array $only): array
    {
        $year = AcademicSession::query()->where('status', AcademicSession::CURRENT)->first();

        if ($year === null) {
            return ['state' => 'outside_year', 'sections' => []];
        }

        $sections = Section::query()->whereHas('schoolClass', static fn (Builder $q) => $q->where('academic_session_id', $year->id))
            ->when($only !== null, static fn (Builder $q) => $q->whereIn('id', $only ?? []))->with('schoolClass')->get()->sortBy([['schoolClass.numeric_level', 'asc'], ['name', 'asc']]);
        $students = StudentEnrollment::query()->where('academic_session_id', $year->id)->whereDate('starts_on', '<=', $day)
            ->where(static fn (Builder $q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $day))->selectRaw('section_id, count(*) as total')->groupBy('section_id')->pluck('total', 'section_id');
        $marks = StudentAttendance::query()->whereDate('date', $day)->selectRaw('section_id, status, count(*) as total')->groupBy('section_id', 'status')->toBase()->get()->groupBy('section_id');

        return ['state' => $this->rules->state($year, $day), 'sections' => array_values($sections->map(static function (Section $section) use ($students, $marks): array {
            $counts = ($marks[$section->id] ?? collect())->pluck('total', 'status')->map(static fn ($n): int => (int) $n)->all();

            return ['section_id' => $section->id, 'class' => $section->schoolClass->name, 'section' => $section->name, 'students' => (int) ($students[$section->id] ?? 0), 'marked' => array_sum($counts), 'counts' => (object) $counts];
        })->all())];
    }
}
