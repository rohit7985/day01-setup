<?php

declare(strict_types=1);

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\ClassSubject;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Domain\Academics\Queries\TeacherDirectory;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/** Assignments are ended, never deleted, so the record of who taught a section survives. */
final class AssignTeacher
{
    public function __construct(private readonly AuditLogger $audit, private readonly TeacherDirectory $teachers) {}

    /** Replaces the class teacher; null leaves the section without one. */
    public function classTeacher(Section $section, ?int $userId, int $actorId): void
    {
        DB::transaction(function () use ($section, $userId, $actorId): void {
            $this->lock($section);
            $current = $section->teachers()->whereNull('subject_id')->first();

            if ($current?->user_id === $userId) {
                return;
            }

            if ($userId !== null) {
                $this->assertTeacher($userId);
            }

            if ($current !== null) {
                $this->end($current);
            }

            if ($userId !== null) {
                $this->start($section, null, $userId, $actorId);
            }
        });
    }

    public function subjectTeacher(Section $section, int $subjectId, int $userId, int $actorId): TeacherAssignment
    {
        return DB::transaction(function () use ($section, $subjectId, $userId, $actorId): TeacherAssignment {
            $this->lock($section);
            $this->assertTeacher($userId);
            $taught = ClassSubject::query()->where('class_id', $section->class_id)->where('subject_id', $subjectId)
                ->where(static fn ($q) => $q->whereNull('stream_id')->when($section->stream_id, static fn ($q) => $q->orWhere('stream_id', $section->stream_id)))
                ->exists();

            if (! $taught) {
                throw ProblemException::field('subject_id', 'subject_not_taught');
            }

            return $section->teachers()->where('subject_id', $subjectId)->where('user_id', $userId)->first()
                ?? $this->start($section, $subjectId, $userId, $actorId);
        });
    }

    public function remove(TeacherAssignment $assignment): void
    {
        DB::transaction(function () use ($assignment): void {
            $this->lock($assignment->section);
            $this->end($assignment->refresh());
        });
    }

    private function lock(Section $section): void
    {
        Section::query()->whereKey($section->id)->lockForUpdate()->firstOrFail()->schoolClass->academicSession->assertOpen();
    }

    private function assertTeacher(int $userId): void
    {
        if (! $this->teachers->query()->where('user_id', $userId)->exists()) {
            throw ProblemException::field('user_id', 'not_a_teacher');
        }
    }

    private function start(Section $section, ?int $subjectId, int $userId, int $actorId): TeacherAssignment
    {
        $assignment = TeacherAssignment::query()->create([
            'section_id' => $section->id, 'subject_id' => $subjectId, 'user_id' => $userId,
            'from_date' => now(config('erp.timezone'))->toDateString(), 'assigned_by' => $actorId,
        ]);
        $this->audit->record('teacher.assigned', $assignment, after: ['section_id' => $section->id, 'subject_id' => $subjectId, 'user_id' => $userId]);

        return $assignment;
    }

    private function end(TeacherAssignment $assignment): void
    {
        if ($assignment->to_date !== null) {
            return;
        }

        $assignment->to_date = now(config('erp.timezone'))->toImmutable();
        $this->audit->saveWithAudit($assignment, 'teacher.unassigned');
    }
}
