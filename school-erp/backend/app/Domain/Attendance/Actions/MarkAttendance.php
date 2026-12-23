<?php

declare(strict_types=1);

namespace App\Domain\Attendance\Actions;

use App\Domain\Academics\Models\Section;
use App\Domain\Attendance\Models\AttendanceCorrection;
use App\Domain\Attendance\Models\StudentAttendance;
use App\Domain\Attendance\Queries\AttendanceRules;
use App\Domain\Attendance\Queries\AttendanceSheet;
use App\Domain\Students\Models\StudentEnrollment;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Marking while a day is open, and corrections after it is locked (W4). */
final class MarkAttendance
{
    public function __construct(
        private readonly AttendanceRules $rules,
        private readonly AttendanceSheet $sheet,
        private readonly AuditLogger $audit,
        private readonly TenantContext $tenant,
    ) {}

    /** @param array<int, string> $marks enrolment id => status */
    public function mark(Section $section, CarbonImmutable $day, array $marks, int $actorId): void
    {
        DB::transaction(function () use ($section, $day, $marks, $actorId): void {
            Section::query()->whereKey($section->id)->lockForUpdate()->first();
            $section->schoolClass->academicSession->assertOpen();
            $state = $this->rules->state($section->schoolClass->academicSession, $day);

            if ($state !== 'open') {
                throw ProblemException::conflict($state === 'locked' ? 'attendance-locked' : 'attendance-not-a-school-day');
            }

            $known = $this->sheet->students($section, $day)->pluck('id')->all();

            if (array_diff(array_keys($marks), $known) !== []) {
                throw ProblemException::field('marks', 'not_in_section');
            }

            $before = StudentAttendance::query()->whereIn('enrollment_id', $known)->whereDate('date', $day)->pluck('status', 'enrollment_id')->all();
            $changed = array_filter($marks, static fn (string $status, int $id): bool => ($before[$id] ?? null) !== $status, ARRAY_FILTER_USE_BOTH);

            if ($changed === []) {
                return;
            }

            $now = now();
            StudentAttendance::query()->upsert(array_map(fn (int $id, string $status): array => [
                'school_id' => $this->tenant->idOrFail(), 'enrollment_id' => $id, 'section_id' => $section->id, 'date' => $day->toDateString(), 'status' => $status,
                'marked_by' => $actorId, 'created_at' => $now, 'updated_at' => $now,
            ], array_keys($changed), $changed), ['enrollment_id', 'date'], ['status', 'marked_by', 'updated_at']);

            $replaced = array_intersect_key($before, $changed);
            $this->audit->record('attendance.marked', $section, $replaced === [] ? null : ['date' => $day->toDateString(), 'changed' => $replaced],
                ['date' => $day->toDateString(), 'changed' => $replaced === [] ? count($changed) : array_intersect_key($changed, $replaced)]);
        });
    }

    public function requestCorrection(StudentEnrollment $enrollment, CarbonImmutable $day, string $status, string $reason, int $actorId): AttendanceCorrection
    {
        return DB::transaction(function () use ($enrollment, $day, $status, $reason, $actorId): AttendanceCorrection {
            StudentEnrollment::query()->whereKey($enrollment->id)->lockForUpdate()->first();
            $enrollment->academicSession->assertOpen();
            $state = $this->rules->state($enrollment->academicSession, $day);

            if ($state !== 'locked') {
                throw ProblemException::conflict($state === 'open' ? 'attendance-still-open' : 'attendance-not-a-school-day');
            }

            if ($day->lt($enrollment->starts_on) || ($enrollment->ends_on !== null && $day->gt($enrollment->ends_on))) {
                throw ProblemException::field('date', 'not_enrolled_then');
            }

            $current = StudentAttendance::query()->where('enrollment_id', $enrollment->id)->whereDate('date', $day)->value('status');

            if ($current === $status) {
                throw ProblemException::field('status', 'attendance_same');
            }

            if (AttendanceCorrection::query()->where('enrollment_id', $enrollment->id)->whereDate('date', $day)->where('status', 'pending')->exists()) {
                throw ProblemException::conflict('correction-pending');
            }

            $correction = AttendanceCorrection::query()->create([
                'enrollment_id' => $enrollment->id, 'date' => $day, 'from_status' => $current, 'to_status' => $status, 'reason' => $reason, 'requested_by' => $actorId,
            ]);
            $this->audit->record('attendance.correction_requested', $correction, ['status' => $current], ['status' => $status, 'date' => $day->toDateString()]);

            return $correction;
        });
    }

    /** Someone other than the person who asked decides. */
    public function decide(AttendanceCorrection $correction, bool $approve, ?string $note, int $actorId): AttendanceCorrection
    {
        return DB::transaction(function () use ($correction, $approve, $note, $actorId): AttendanceCorrection {
            $correction = AttendanceCorrection::query()->with('enrollment')->lockForUpdate()->findOrFail($correction->id);

            if ($correction->status !== 'pending') {
                throw ProblemException::conflict('correction-decided');
            }

            if ($correction->requested_by === $actorId) {
                throw ProblemException::conflict('correction-own');
            }

            if ($approve) {
                $correction->enrollment->academicSession->assertOpen();
            }

            $correction->update(['status' => $approve ? 'approved' : 'rejected', 'decided_by' => $actorId, 'decided_at' => now(), 'decision_note' => $note]);

            if ($approve) {
                $row = StudentAttendance::query()->where('enrollment_id', $correction->enrollment_id)->whereDate('date', $correction->date)->first()
                    ?? new StudentAttendance(['enrollment_id' => $correction->enrollment_id, 'section_id' => $correction->enrollment->section_id, 'date' => $correction->date]);
                $row->fill(['status' => $correction->to_status, 'marked_by' => $actorId])->save();
            }

            $this->audit->record($approve ? 'attendance.corrected' : 'attendance.correction_rejected', $correction, ['status' => $correction->from_status],
                ['status' => $approve ? $correction->to_status : $correction->from_status, 'date' => $correction->date->toDateString()]);

            return $correction;
        });
    }
}
