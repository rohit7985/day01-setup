<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Students\Jobs\RunStudentImport;
use App\Domain\Students\Models\StudentImport;
use App\Domain\Students\Queries\CheckImport;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Sheets;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Upload and check, then add the good rows on confirmation. The file is deleted as soon as it is not needed. */
final class ImportStudents
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly CheckImport $check,
        private readonly AdmitStudent $admit,
        private readonly AuditLogger $audit,
    ) {}

    /** @return array{import: StudentImport, problems: list<array{line: int, name: string, errors: list<string>}>} */
    public function preview(UploadedFile $file, int $sessionId, int $actorId): array
    {
        $csv = Sheets::isCsv($file);
        $rows = ($this->check)((string) $file->getRealPath(), $csv, $sessionId);
        $path = $this->tenant->storagePath('imports/'.Str::ulid().($csv ? '.csv' : '.xlsx'));
        Storage::put($path, $file->getContent());
        $bad = array_values(array_filter($rows, static fn (array $row): bool => $row['errors'] !== []));
        $import = StudentImport::query()->create([
            'academic_session_id' => $sessionId, 'file_path' => $path, 'total_rows' => count($rows), 'valid_rows' => count($rows) - count($bad), 'created_by' => $actorId,
        ]);

        return ['import' => $import, 'problems' => array_map(static fn (array $row): array => ['line' => $row['line'], 'name' => $row['name'], 'errors' => $row['errors']], $bad)];
    }

    /** Queues the import. Asking twice starts it once. */
    public function confirm(StudentImport $import): StudentImport
    {
        if ($import->valid_rows === 0) {
            throw ProblemException::conflict('import-nothing-valid');
        }

        $started = StudentImport::query()->whereKey($import->id)->where('status', 'previewed')->update(['status' => 'running']);

        if ($started === 0) {
            throw ProblemException::conflict('import-already-used');
        }

        RunStudentImport::dispatch($this->tenant->idOrFail(), $import->id);

        return $import->refresh();
    }

    /** Checks the file again, because the register may have changed, and adds every good row or none. */
    public function run(StudentImport $import): void
    {
        if ($import->status !== 'running' || $import->file_path === null) {
            return;
        }

        try {
            $import->academicSession->assertOpen();
            $created = $this->withLocalCopy($import->file_path, fn (string $path): int => DB::transaction(function () use ($path, $import): int {
                $good = array_filter(($this->check)($path, str_ends_with($path, '.csv'), $import->academic_session_id), static fn (array $row): bool => $row['errors'] === []);

                foreach ($good as $row) {
                    ($this->admit)($row['data'], $import->created_by, true);
                }

                return count($good);
            }));
            $import->update(['status' => 'done', 'created_rows' => $created]);
            $this->audit->record('student.imported', $import, after: ['students' => $created], actorId: $import->created_by);
        } catch (Throwable $e) {
            $import->update(['status' => 'failed']);
            report($e);
        } finally {
            $this->discard($import);
        }
    }

    public function discard(StudentImport $import): void
    {
        if ($import->file_path !== null) {
            Storage::delete($import->file_path);
            $import->update(['file_path' => null] + ($import->status === 'previewed' ? ['status' => 'expired'] : []));
        }
    }

    /** The spreadsheet reader needs a real file, whatever disk the original is on. */
    private function withLocalCopy(string $stored, callable $use): int
    {
        $temporary = (string) tempnam(sys_get_temp_dir(), 'import');
        $path = $temporary.'.'.pathinfo($stored, PATHINFO_EXTENSION);
        file_put_contents($path, Storage::get($stored));

        try {
            return $use($path);
        } finally {
            @unlink($path);
            @unlink($temporary);
        }
    }
}
