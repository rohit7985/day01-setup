<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** A student's section and roll number within a year. */
final class PlaceStudent
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function create(Student $student, Section $section, string $entryType, int $actorId, ?int $rollNo, CarbonImmutable $startsOn, ?int $promotedFrom = null): StudentEnrollment
    {
        $this->reserve($section, $rollNo);

        return StudentEnrollment::query()->create([
            'student_id' => $student->id, 'academic_session_id' => $section->schoolClass->academic_session_id, 'class_id' => $section->class_id,
            'section_id' => $section->id, 'roll_no' => $rollNo, 'entry_type' => $entryType, 'starts_on' => $startsOn, 'promoted_from_id' => $promotedFrom, 'created_by' => $actorId,
        ]);
    }

    /** Another section or roll number in the same year. Moving to a different class is a correction, and is logged as one. */
    public function move(StudentEnrollment $enrollment, Section $section, ?int $rollNo): StudentEnrollment
    {
        return DB::transaction(function () use ($enrollment, $section, $rollNo): StudentEnrollment {
            if ($section->schoolClass->academic_session_id !== $enrollment->academic_session_id) {
                throw ProblemException::field('section_id', 'section_other_year');
            }

            $this->reserve($section, $rollNo, $enrollment);
            $enrollment->fill(['class_id' => $section->class_id, 'section_id' => $section->id, 'roll_no' => $rollNo]);
            $this->audit->saveWithAudit($enrollment, 'student.moved');

            return $enrollment;
        });
    }

    /** Numbers a section 1, 2, 3... by name. Students who have left keep no number. */
    public function numberByName(Section $section): int
    {
        return DB::transaction(function () use ($section): int {
            $this->lock($section);
            $rows = StudentEnrollment::query()->where('section_id', $section->id)->with('student')->get();
            // Cleared first, so no number is briefly held twice.
            StudentEnrollment::query()->where('section_id', $section->id)->update(['roll_no' => null]);
            $present = $rows->whereNull('ends_on')->sortBy(static fn (StudentEnrollment $row): string => mb_strtolower($row->student->name()).$row->id)->values();

            foreach ($present as $index => $row) {
                StudentEnrollment::query()->whereKey($row->id)->update(['roll_no' => $index + 1]);
            }

            $this->audit->record('section.roll_numbers_assigned', $section, after: ['students' => $present->count()]);

            return $present->count();
        });
    }

    private function lock(Section $section): void
    {
        Section::query()->whereKey($section->id)->lockForUpdate()->firstOrFail()->schoolClass->academicSession->assertOpen();
    }

    private function reserve(Section $section, ?int $rollNo, ?StudentEnrollment $current = null): void
    {
        $this->lock($section);
        $others = StudentEnrollment::query()->where('section_id', $section->id)->when($current, static fn ($q) => $q->whereKeyNot($current?->id));

        if ($rollNo !== null && (clone $others)->where('roll_no', $rollNo)->exists()) {
            throw ProblemException::field('roll_no', 'roll_no_taken', ['number' => $rollNo]);
        }

        if ($section->capacity !== null && $current?->section_id !== $section->id && $others->whereNull('ends_on')->count() >= $section->capacity) {
            throw ProblemException::field('section_id', 'section_full', ['capacity' => $section->capacity]);
        }
    }
}
