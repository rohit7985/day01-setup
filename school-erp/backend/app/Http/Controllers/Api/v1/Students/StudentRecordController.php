<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Students;

use App\Domain\Students\Actions\ManageGuardians;
use App\Domain\Students\Actions\RecordConsent;
use App\Domain\Students\Actions\StudentFiles;
use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentDocument;
use App\Domain\Students\Queries\StudentAccess;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StrictRequest;
use App\Http\Requests\Students\AddGuardianRequest;
use App\Http\Requests\Students\ConsentRequest;
use App\Http\Requests\Students\DocumentRequest;
use App\Http\Requests\Students\LinkGuardianRequest;
use App\Http\Requests\Students\PhotoRequest;
use App\Http\Requests\Students\UpdateGuardianRequest;
use App\Http\Requests\Students\VerifyDocumentRequest;
use App\Http\Resources\StudentDocumentResource;
use App\Http\Resources\StudentResource;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Guardians, consent, photo and documents of one student. */
class StudentRecordController
{
    public function __construct(private readonly StudentAccess $access) {}

    /** To link a brother or sister: guardians already known here, found by phone or name. */
    public function guardians(ListRequest $request): JsonResponse
    {
        $page = $request->paginate(Guardian::query()->with('students'), ['mobile', 'name'], ['name'], 'name');

        return response()->json(['data' => collect($page->items())->map(static fn (Guardian $g): array => [
            'id' => $g->id, 'name' => $g->name, 'mobile' => $g->mobile, 'children' => $g->students->map(static fn (Student $s): string => $s->name())->values()->all(),
        ])->all()]);
    }

    public function addGuardian(AddGuardianRequest $request, int $student, ManageGuardians $manage): JsonResponse
    {
        $found = $this->find($request, $student, 'student.update');
        $manage->attach($found, $request->validated());

        return $this->record($found)->response()->setStatusCode(201);
    }

    public function linkGuardian(LinkGuardianRequest $request, int $student, int $guardian, ManageGuardians $manage): StudentResource
    {
        $found = $this->find($request, $student, 'student.sibling_link');
        $manage->attach($found, ['guardian_id' => Guardian::query()->findOrFail($guardian)->id] + $request->validated());

        return $this->record($found);
    }

    public function updateGuardian(UpdateGuardianRequest $request, int $student, int $guardian, ManageGuardians $manage): StudentResource
    {
        $found = $this->find($request, $student, 'student.update');
        $manage->update($found, Guardian::query()->findOrFail($guardian), $request->validated());

        return $this->record($found);
    }

    public function removeGuardian(ListRequest $request, int $student, int $guardian, ManageGuardians $manage): StudentResource
    {
        $found = $this->find($request, $student, 'student.update');
        $manage->detach($found, Guardian::query()->findOrFail($guardian));

        return $this->record($found);
    }

    public function consents(ConsentRequest $request, int $student, RecordConsent $consent): StudentResource
    {
        $found = $this->find($request, $student, 'student.update');
        /** @var list<string> $purposes */
        $purposes = $request->validated('purposes');
        $consent->set($found, $purposes, $request->integer('guardian_id'), $request->actor()->id);

        return $this->record($found);
    }

    public function photo(ListRequest $request, int $student): Response
    {
        return PrivateFile::inline($this->find($request, $student, 'student.view')->photo_path, 'image/jpeg');
    }

    public function savePhoto(PhotoRequest $request, int $student, StudentFiles $files): StudentResource
    {
        $found = $this->find($request, $student, 'student.update');
        /** @var UploadedFile $photo */
        $photo = $request->file('photo');
        $files->savePhoto($found, $photo);

        return $this->record($found);
    }

    public function deletePhoto(ListRequest $request, int $student, StudentFiles $files): StudentResource
    {
        $found = $this->find($request, $student, 'student.update');
        $files->deletePhoto($found);

        return $this->record($found);
    }

    public function documents(ListRequest $request, int $student): AnonymousResourceCollection
    {
        return StudentDocumentResource::collection($this->find($request, $student, 'student.document.upload')->documents);
    }

    public function addDocument(DocumentRequest $request, int $student, StudentFiles $files): JsonResponse
    {
        $found = $this->find($request, $student, 'student.document.upload');
        /** @var UploadedFile $file */
        $file = $request->file('file');

        return (new StudentDocumentResource($files->addDocument(['student_id' => $found->id, 'title' => $request->string('title')->value()], $file, $request->actor()->id)))->response()->setStatusCode(201);
    }

    public function document(ListRequest $request, int $studentDocument): Response
    {
        $document = $this->findDocument($request, $studentDocument);

        return PrivateFile::download($document->file_path, $document->mime, $document->title);
    }

    public function verifyDocument(VerifyDocumentRequest $request, int $studentDocument, StudentFiles $files): StudentDocumentResource
    {
        return new StudentDocumentResource($files->verifyDocument($this->findDocument($request, $studentDocument), $request->boolean('verified'), $request->actor()->id));
    }

    public function deleteDocument(ListRequest $request, int $studentDocument, StudentFiles $files): Response
    {
        $files->deleteDocument($this->findDocument($request, $studentDocument));

        return response()->noContent();
    }

    private function find(StrictRequest $request, int $id, string $permission): Student
    {
        return $this->access->visible($request->actor(), $permission)->findOrFail($id);
    }

    private function findDocument(StrictRequest $request, int $id): StudentDocument
    {
        $document = StudentDocument::query()->whereNotNull('student_id')->findOrFail($id);
        $this->find($request, (int) $document->student_id, 'student.document.upload');

        return $document;
    }

    private function record(Student $student): StudentResource
    {
        return new StudentResource(Student::query()->with(StudentResource::relations())->findOrFail($student->id));
    }
}
