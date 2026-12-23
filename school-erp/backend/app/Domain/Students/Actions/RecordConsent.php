<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Students\Models\ConsentRecord;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentGuardian;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

/** Keeps what the guardian agreed to in step with what they say now. Old answers stay on record. */
final class RecordConsent
{
    public function __construct(private readonly AuditLogger $audit, private readonly StudentFiles $files) {}

    /** @param list<string> $purposes everything the guardian agrees to; anything else active is withdrawn */
    public function set(Student $student, array $purposes, int $guardianId, int $actorId): void
    {
        $photoWithdrawn = DB::transaction(function () use ($student, $purposes, $guardianId, $actorId): bool {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if (StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardianId)->doesntExist()) {
                throw ProblemException::field('guardian_id', 'not_a_guardian');
            }

            $active = $student->consents()->whereNull('withdrawn_at')->get()->toBase()->keyBy('purpose');
            $withdrawn = $active->except($purposes);

            foreach ($withdrawn as $record) {
                $record->update(['withdrawn_at' => now(), 'withdrawal_recorded_by' => $actorId]);
            }

            $added = array_values(array_diff($purposes, $active->keys()->all()));

            foreach ($added as $purpose) {
                ConsentRecord::query()->create([
                    'student_id' => $student->id, 'guardian_id' => $guardianId, 'purpose' => $purpose,
                    'notice_version' => ConsentRecord::NOTICE_VERSION, 'granted_at' => now(), 'recorded_by' => $actorId,
                ]);
            }

            if ($added !== [] || $withdrawn->isNotEmpty()) {
                $this->audit->record('student.consent_changed', $student, ['withdrawn' => $withdrawn->keys()->all()], ['given' => $added, 'guardian_id' => $guardianId]);
            }

            return $withdrawn->has('photo');
        });

        if ($photoWithdrawn) {
            $this->files->deletePhoto($student->refresh());
        }
    }
}
