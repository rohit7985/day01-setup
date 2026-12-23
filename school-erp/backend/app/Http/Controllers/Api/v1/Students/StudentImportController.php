<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Students;

use App\Domain\Students\Actions\ImportStudents;
use App\Domain\Students\Models\StudentImport;
use App\Domain\Students\Support\StudentSheet;
use App\Http\Requests\ListRequest;
use App\Http\Requests\Students\ImportRequest;
use App\Support\Sheets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Adding many students from Excel: download the sheet, upload it, read the problems, confirm. */
class StudentImportController
{
    public function template(): BinaryFileResponse
    {
        return Sheets::download('students.xlsx', array_values(StudentSheet::COLUMNS), []);
    }

    public function preview(ImportRequest $request, ImportStudents $import): JsonResponse
    {
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $result = $import->preview($file, $request->integer('academic_session_id'), $request->actor()->id);

        return response()->json(['data' => self::summary($result['import']) + ['problems' => array_slice($result['problems'], 0, 200)]], 201);
    }

    public function show(int $studentImport): JsonResponse
    {
        return response()->json(['data' => self::summary(StudentImport::query()->findOrFail($studentImport))]);
    }

    public function confirm(ListRequest $request, int $studentImport, ImportStudents $import): JsonResponse
    {
        return response()->json(['data' => self::summary($import->confirm(StudentImport::query()->findOrFail($studentImport)))]);
    }

    /** @return array{id: int, status: string, total_rows: int, valid_rows: int, created_rows: int} */
    private static function summary(StudentImport $import): array
    {
        return ['id' => $import->id, 'status' => $import->status, 'total_rows' => $import->total_rows, 'valid_rows' => $import->valid_rows, 'created_rows' => $import->created_rows];
    }
}
