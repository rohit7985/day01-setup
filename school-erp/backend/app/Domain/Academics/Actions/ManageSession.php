<?php

declare(strict_types=1);

namespace App\Domain\Academics\Actions;

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

final class ManageSession
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array{name: string, start_date: string, end_date: string, copy_from?: int|null} $data */
    public function create(array $data, int $actorId): AcademicSession
    {
        return DB::transaction(function () use ($data, $actorId): AcademicSession {
            $source = isset($data['copy_from']) ? AcademicSession::query()->findOrFail($data['copy_from']) : null;
            $this->assertNoOverlap($data['start_date'], $data['end_date']);
            $session = AcademicSession::query()->create([
                'name' => $data['name'], 'start_date' => $data['start_date'], 'end_date' => $data['end_date'], 'created_by' => $actorId,
            ]);

            if ($source !== null) {
                $this->copyStructure($source, $session);
            }

            $this->audit->record('academic_session.created', $session, after: $data);

            return $session;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(AcademicSession $session, array $data): AcademicSession
    {
        return DB::transaction(function () use ($session, $data): AcademicSession {
            $session->assertOpen();
            $session->fill($data);

            if ($session->end_date <= $session->start_date) {
                throw ProblemException::field('end_date', 'session_end_before_start');
            }

            $this->assertNoOverlap($session->start_date->toDateString(), $session->end_date->toDateString(), $session->id);
            $this->audit->saveWithAudit($session, 'academic_session.updated');

            return $session;
        });
    }

    /** Makes this the running year and closes the one before it. Closing cannot be undone. */
    public function activate(AcademicSession $session): AcademicSession
    {
        return DB::transaction(function () use ($session): AcademicSession {
            // Lock every year of the school, so two people cannot start two years at once.
            $all = AcademicSession::query()->lockForUpdate()->get()->keyBy('id');
            $session = $all[$session->id];

            if ($session->status !== AcademicSession::DRAFT) {
                throw ProblemException::conflict('session-not-draft');
            }

            if ($session->classes()->doesntExist()) {
                throw ProblemException::conflict('session-without-classes');
            }

            foreach ($all->where('status', AcademicSession::CURRENT) as $running) {
                $running->status = AcademicSession::CLOSED;
                $this->audit->saveWithAudit($running, 'academic_session.closed');
            }

            $session->status = AcademicSession::CURRENT;
            $this->audit->saveWithAudit($session, 'academic_session.started');

            return $session;
        });
    }

    private function assertNoOverlap(string $start, string $end, ?int $except = null): void
    {
        $clash = AcademicSession::query()->when($except, static fn ($q) => $q->whereKeyNot($except))
            ->where('start_date', '<=', $end)->where('end_date', '>=', $start)->value('name');

        if ($clash !== null) {
            throw ProblemException::field('start_date', 'session_overlap', ['name' => $clash]);
        }
    }

    /** Classes, sections and subjects start each year anew; teachers are assigned again on purpose. */
    private function copyStructure(AcademicSession $from, AcademicSession $to): void
    {
        foreach ($from->classes()->with(['sections', 'classSubjects'])->orderBy('numeric_level')->get() as $class) {
            $copy = SchoolClass::query()->create(['academic_session_id' => $to->id, 'name' => $class->name, 'numeric_level' => $class->numeric_level]);

            foreach ($class->sections as $section) {
                $copy->sections()->create($section->only(['name', 'stream_id', 'capacity', 'room']));
            }

            foreach ($class->classSubjects as $row) {
                $copy->classSubjects()->create($row->only(['subject_id', 'stream_id', 'is_compulsory']));
            }
        }
    }
}
