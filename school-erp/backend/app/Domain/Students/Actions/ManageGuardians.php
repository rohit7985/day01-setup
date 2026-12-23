<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentGuardian;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class ManageGuardians
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Links a guardian: one that exists (guardian_id), the same person already known by name and
     * mobile, or a new one. This is how brothers and sisters end up with one parent record.
     *
     * @param  array<string, mixed>  $data
     */
    public function attach(Student $student, array $data): Guardian
    {
        return DB::transaction(function () use ($student, $data): Guardian {
            Student::query()->whereKey($student->id)->lockForUpdate()->firstOrFail();
            $guardian = isset($data['guardian_id'])
                ? Guardian::query()->findOrFail($data['guardian_id'])
                : Guardian::query()->where('mobile', $data['mobile'])->where('name', trim((string) $data['name']))->first()
                    ?? Guardian::query()->create(Arr::only($data, ['name', 'mobile', 'email']));

            if (StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->exists()) {
                throw ProblemException::field('guardian_id', 'guardian_twice');
            }

            $first = StudentGuardian::query()->where('student_id', $student->id)->doesntExist();
            $primary = $first || ($data['is_primary'] ?? false);
            $this->clearPrimary($student, $primary);
            StudentGuardian::query()->create([
                'student_id' => $student->id, 'guardian_id' => $guardian->id, 'relation' => $data['relation'],
                'is_primary' => $primary, 'is_emergency_contact' => $data['is_emergency_contact'] ?? $first,
            ]);
            $this->audit->record('student.guardian_added', $student, after: ['guardian_id' => $guardian->id, 'relation' => $data['relation']]);

            return $guardian;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Student $student, Guardian $guardian, array $data): void
    {
        DB::transaction(function () use ($student, $guardian, $data): void {
            $link = StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->lockForUpdate()->firstOrFail();
            $guardian->fill(Arr::only($data, ['name', 'mobile', 'email']));
            $this->audit->saveWithAudit($guardian, 'guardian.updated');

            if (($data['is_primary'] ?? null) === false && $link->is_primary) {
                throw ProblemException::field('is_primary', 'primary_guardian_needed');
            }

            $this->clearPrimary($student, ! $link->is_primary && ($data['is_primary'] ?? false));
            $link->fill(Arr::only($data, ['relation', 'is_primary', 'is_emergency_contact']));
            $this->audit->saveWithAudit($link, 'student.guardian_changed');
        });
    }

    /** Unlinks only: the guardian may have other children here, and consent records point to them. */
    public function detach(Student $student, Guardian $guardian): void
    {
        DB::transaction(function () use ($student, $guardian): void {
            $link = StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->lockForUpdate()->firstOrFail();

            if ($link->is_primary) {
                throw ProblemException::conflict('primary-guardian');
            }

            $this->audit->record('student.guardian_removed', $student, before: ['guardian_id' => $guardian->id, 'relation' => $link->relation]);
            $link->delete();
        });
    }

    private function clearPrimary(Student $student, bool $needed): void
    {
        if ($needed) {
            StudentGuardian::query()->where('student_id', $student->id)->where('is_primary', true)->update(['is_primary' => false]);
        }
    }
}
