<?php

declare(strict_types=1);

namespace App\Domain\Students\Jobs;

use App\Domain\Students\Actions\ImportStudents;
use App\Domain\Students\Models\StudentImport;
use App\Support\Tenancy\InSchool;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Not retried: a failed run adds nobody, and the person can upload the file again. */
final class RunStudentImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80; // below the queue's retry_after of 90

    public function __construct(public readonly int $schoolId, public readonly int $importId)
    {
        $this->afterCommit();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InSchool($this->schoolId)];
    }

    public function handle(ImportStudents $import): void
    {
        $import->run(StudentImport::query()->findOrFail($this->importId));
    }
}
