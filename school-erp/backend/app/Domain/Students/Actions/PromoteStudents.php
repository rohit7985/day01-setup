<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Moves a class into the next year (W2.3). It only ever adds enrolments: last year's rows are not touched. */
final class PromoteStudents
{
    public const ACTIONS = ['promote', 'retain', 'graduate', 'skip'];

    public function __construct(private readonly PlaceStudent $place, private readonly AuditLogger $audit) {}

    /** @return array{students: list<array<string, mixed>>, sections: list<array{id: int, name: string, level: int}>, level: int} a proposal; nothing is stored */
    public function propose(SchoolClass $from, AcademicSession $to): array
    {
        $this->assertLater($from, $to);
        $sections = Section::query()->whereHas('schoolClass', static fn (Builder $q) => $q->where('academic_session_id', $to->id)->whereIn('numeric_level', [$from->numeric_level, $from->numeric_level + 1]))
            ->with('schoolClass')->get()->sortBy([['schoolClass.numeric_level', 'asc'], ['name', 'asc']])->values();
        $next = $sections->filter(static fn (Section $s): bool => $s->schoolClass->numeric_level === $from->numeric_level + 1);

        return [
            'level' => $from->numeric_level,
            'sections' => $sections->map(static fn (Section $s): array => ['id' => $s->id, 'name' => $s->schoolClass->name.' '.$s->name, 'level' => $s->schoolClass->numeric_level])->all(),
            'students' => $this->waiting($from, $to)->with(['student', 'section'])->get()->sortBy([['section.name', 'asc'], ['roll_no', 'asc'], ['id', 'asc']])->values()
                ->map(static fn (StudentEnrollment $row): array => [
                    'enrollment_id' => $row->id, 'name' => $row->student->name(), 'admission_number' => $row->student->admission_number, 'section' => $row->section->name, 'roll_no' => $row->roll_no,
                    'action' => match (true) {
                        $next->isNotEmpty() => 'promote', $from->numeric_level === 12 => 'graduate', default => 'skip'
                    },
                    'section_id' => ($next->firstWhere('name', $row->section->name) ?? $next->first())?->id,
                ])->all(),
        ];
    }

    /**
     * @param  list<array{enrollment_id: int, action: string, section_id?: int|null}>  $rows
     * @return array{promoted: int, retained: int, graduated: int, skipped: int}
     */
    public function run(SchoolClass $from, AcademicSession $to, array $rows, int $actorId): array
    {
        $this->assertLater($from, $to);

        return DB::transaction(function () use ($from, $to, $rows, $actorId): array {
            $waiting = $this->waiting($from, $to)->with('student')->lockForUpdate()->get()->keyBy('id');
            $sections = Section::query()->with('schoolClass')->findMany(array_filter(array_column($rows, 'section_id')))->keyBy('id');
            $done = ['promoted' => 0, 'retained' => 0, 'graduated' => 0, 'skipped' => 0];

            foreach ($rows as $index => $row) {
                $old = $waiting[$row['enrollment_id']] ?? throw ProblemException::field("rows.$index.enrollment_id", 'promotion_not_waiting');

                if ($row['action'] === 'skip') {
                    $done['skipped']++;

                    continue;
                }

                if ($row['action'] === 'graduate') {
                    $old->student->forceFill(['status' => 'graduated', 'left_on' => $from->academicSession->end_date, 'leaving_reason' => null]);
                    $this->audit->saveWithAudit($old->student, 'student.graduated');
                    $done['graduated']++;

                    continue;
                }

                $section = $sections[$row['section_id'] ?? 0] ?? null;
                $level = $from->numeric_level + ($row['action'] === 'promote' ? 1 : 0);

                if ($section === null || $section->schoolClass->academic_session_id !== $to->id || $section->schoolClass->numeric_level !== $level) {
                    throw ProblemException::field("rows.$index.section_id", 'promotion_section', ['level' => $level]);
                }

                $entry = $row['action'] === 'promote' ? StudentEnrollment::PROMOTED : StudentEnrollment::RETAINED;
                $this->place->create($old->student, $section, $entry, $actorId, null, $to->start_date, $old->id);
                $done[$entry]++;
            }

            $this->audit->record('promotion.run', $from, after: ['to' => $to->name] + $done);

            return $done;
        });
    }

    /** @return Builder<StudentEnrollment> still at school, in this class to the end, with no place in the target year */
    private function waiting(SchoolClass $from, AcademicSession $to): Builder
    {
        return StudentEnrollment::query()->where('class_id', $from->id)->whereNull('ends_on')
            ->whereHas('student', static fn (Builder $q) => $q->where('status', Student::ACTIVE)
                ->whereDoesntHave('enrollments', static fn (Builder $e) => $e->where('academic_session_id', $to->id)));
    }

    private function assertLater(SchoolClass $from, AcademicSession $to): void
    {
        $to->assertOpen();

        if ($to->start_date->lte($from->academicSession->start_date)) {
            throw ProblemException::field('to_session_id', 'promotion_year');
        }
    }
}
