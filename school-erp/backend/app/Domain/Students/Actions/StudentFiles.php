<?php

declare(strict_types=1);

namespace App\Domain\Students\Actions;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentDocument;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\ImageCleaner;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Photos and documents, under the school's own private folder (ADR-009). */
final class StudentFiles
{
    public function __construct(private readonly TenantContext $tenant, private readonly AuditLogger $audit) {}

    public function savePhoto(Student $student, UploadedFile $file): void
    {
        if ($student->consents()->whereNull('withdrawn_at')->where('purpose', 'photo')->doesntExist()) {
            throw ProblemException::conflict('photo-consent-missing');
        }

        $old = $student->photo_path;
        $path = $this->tenant->storagePath('students/'.$student->id.'/'.Str::ulid().'.jpg');
        Storage::put($path, ImageCleaner::jpeg($file->getContent(), 600));
        $student->forceFill(['photo_path' => $path])->save();
        $this->audit->record('student.photo_changed', $student);

        if ($old !== null) {
            Storage::delete($old);
        }
    }

    public function deletePhoto(Student $student): void
    {
        if ($student->photo_path === null) {
            return;
        }

        $path = $student->photo_path;
        $student->forceFill(['photo_path' => null])->save();
        $this->audit->record('student.photo_deleted', $student);
        Storage::delete($path);
    }

    /** @param array{student_id?: int, application_id?: int, requirement_id?: int|null, title: string} $owner */
    public function addDocument(array $owner, UploadedFile $file, int $actorId): StudentDocument
    {
        // The type is read from the content, never from the name or the browser's claim.
        $pdf = $file->getMimeType() === 'application/pdf';
        $bytes = $pdf ? $file->getContent() : ImageCleaner::jpeg($file->getContent(), 2400);
        $path = $this->tenant->storagePath('documents/'.Str::ulid().($pdf ? '.pdf' : '.jpg'));
        Storage::put($path, $bytes);
        $document = StudentDocument::query()->create($owner + [
            'file_path' => $path, 'mime' => $pdf ? 'application/pdf' : 'image/jpeg', 'size_bytes' => strlen($bytes), 'uploaded_by' => $actorId,
        ]);
        $this->audit->record('student_document.added', $document, after: ['title' => $document->title]);

        return $document;
    }

    public function verifyDocument(StudentDocument $document, bool $verified, int $actorId): StudentDocument
    {
        $document->fill($verified ? ['verified_at' => $document->verified_at ?? now(), 'verified_by' => $actorId] : ['verified_at' => null, 'verified_by' => null]);
        $this->audit->saveWithAudit($document, 'student_document.checked');

        return $document;
    }

    public function deleteDocument(StudentDocument $document): void
    {
        $this->audit->record('student_document.deleted', $document, before: ['title' => $document->title]);
        $document->delete();
        Storage::delete($document->file_path);
    }
}
