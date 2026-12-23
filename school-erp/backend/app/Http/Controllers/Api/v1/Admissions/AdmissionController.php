<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Admissions;

use App\Domain\Admissions\Actions\ManageAdmission;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionEnquiry;
use App\Domain\Admissions\Models\DocumentRequirement;
use App\Domain\Students\Actions\StudentFiles;
use App\Domain\Students\Models\StudentDocument;
use App\Http\Requests\Admissions\ApplicationDocumentRequest;
use App\Http\Requests\Admissions\EnrolRequest;
use App\Http\Requests\Admissions\SaveApplicationRequest;
use App\Http\Requests\Admissions\SaveEnquiryRequest;
use App\Http\Requests\Admissions\SaveRequirementRequest;
use App\Http\Requests\Admissions\StepRequest;
use App\Http\Requests\ListRequest;
use App\Http\Requests\Students\VerifyDocumentRequest;
use App\Http\Resources\ApplicationResource;
use App\Http\Resources\EnquiryResource;
use App\Http\Resources\StudentDocumentResource;
use App\Support\Audit\AuditLogger;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Enquiries, applications and the papers asked for (W3). */
class AdmissionController
{
    public function __construct(private readonly ManageAdmission $manage) {}

    public function enquiries(ListRequest $request): AnonymousResourceCollection
    {
        $query = AdmissionEnquiry::query()->with('academicSession')
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status))
            ->when($request->filter('due'), static fn ($q) => $q->due());

        return EnquiryResource::collection($request->paginate($query, ['child_name', 'guardian_name', 'mobile'], ['created_at', 'follow_up_on']));
    }

    public function storeEnquiry(SaveEnquiryRequest $request): JsonResponse
    {
        $enquiry = $this->manage->saveEnquiry(new AdmissionEnquiry(['created_by' => $request->actor()->id]), $request->validated());

        return (new EnquiryResource($enquiry))->response()->setStatusCode(201);
    }

    public function updateEnquiry(SaveEnquiryRequest $request, int $enquiry): EnquiryResource
    {
        return new EnquiryResource($this->manage->saveEnquiry(AdmissionEnquiry::query()->findOrFail($enquiry), $request->validated()));
    }

    public function applications(ListRequest $request): AnonymousResourceCollection
    {
        $query = AdmissionApplication::query()->with('academicSession')
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status))
            ->when($request->filter('session'), static fn ($q, $session) => $q->where('academic_session_id', $session))
            ->when($request->filter('level'), static fn ($q, $level) => $q->where('class_level', $level));

        return ApplicationResource::collection($request->paginate($query, ['application_no', 'first_name', 'last_name', 'guardian_name', 'mobile'], ['created_at', 'application_no']));
    }

    public function show(int $application): ApplicationResource
    {
        return new ApplicationResource(AdmissionApplication::query()->with(['academicSession', 'documents', 'events.actor'])->findOrFail($application));
    }

    public function store(SaveApplicationRequest $request): JsonResponse
    {
        return $this->show($this->manage->apply($request->validated(), $request->actor()->id)->id)->response()->setStatusCode(201);
    }

    /** The front desk may turn an enquiry into an application without access to the applications themselves. */
    public function convert(SaveApplicationRequest $request, int $enquiry): JsonResponse
    {
        $application = $this->manage->apply($request->validated(), $request->actor()->id, AdmissionEnquiry::query()->findOrFail($enquiry));

        return $this->show($application->id)->response()->setStatusCode(201);
    }

    public function update(SaveApplicationRequest $request, int $application): ApplicationResource
    {
        $this->manage->update(AdmissionApplication::query()->findOrFail($application), $request->validated());

        return $this->show($application);
    }

    public function submit(StepRequest $request, int $application): ApplicationResource
    {
        return $this->move($request, $application, 'submitted');
    }

    public function verify(StepRequest $request, int $application): ApplicationResource
    {
        return $this->move($request, $application, 'verified');
    }

    public function assess(StepRequest $request, int $application): ApplicationResource
    {
        return $this->move($request, $application, 'assessed');
    }

    public function approve(StepRequest $request, int $application): ApplicationResource
    {
        return $this->move($request, $application, 'approved');
    }

    public function reject(StepRequest $request, int $application): ApplicationResource
    {
        return $this->move($request, $application, 'rejected');
    }

    public function withdraw(StepRequest $request, int $application): ApplicationResource
    {
        return $this->move($request, $application, 'withdrawn');
    }

    public function enrol(EnrolRequest $request, int $application): ApplicationResource
    {
        $this->manage->enrol(AdmissionApplication::query()->findOrFail($application), $request->safe()->except('allow_duplicate'), $request->actor()->id, $request->boolean('allow_duplicate'));

        return $this->show($application);
    }

    public function addDocument(ApplicationDocumentRequest $request, int $application, StudentFiles $files): JsonResponse
    {
        $found = AdmissionApplication::query()->findOrFail($application);
        /** @var UploadedFile $file */
        $file = $request->file('file');
        $owner = ['application_id' => $found->id, 'requirement_id' => $request->validated('requirement_id') === null ? null : $request->integer('requirement_id'), 'title' => $request->string('title')->value()];

        return (new StudentDocumentResource($files->addDocument($found->student_id === null ? $owner : $owner + ['student_id' => $found->student_id], $file, $request->actor()->id)))->response()->setStatusCode(201);
    }

    public function document(int $application, int $studentDocument): Response
    {
        $document = $this->findDocument($application, $studentDocument);

        return PrivateFile::download($document->file_path, $document->mime, $document->title);
    }

    public function verifyDocument(VerifyDocumentRequest $request, int $application, int $studentDocument, StudentFiles $files): StudentDocumentResource
    {
        return new StudentDocumentResource($files->verifyDocument($this->findDocument($application, $studentDocument), $request->boolean('verified'), $request->actor()->id));
    }

    public function deleteDocument(int $application, int $studentDocument, StudentFiles $files): Response
    {
        $files->deleteDocument($this->findDocument($application, $studentDocument));

        return response()->noContent();
    }

    public function requirements(): JsonResponse
    {
        return response()->json(['data' => DocumentRequirement::query()->orderBy('name')->get()->map(self::requirement(...))]);
    }

    public function storeRequirement(SaveRequirementRequest $request, AuditLogger $audit): JsonResponse
    {
        $created = DocumentRequirement::query()->create($request->validated());
        $audit->record('document_requirement.created', $created, after: $request->validated());

        return response()->json(['data' => self::requirement($created)], 201);
    }

    public function updateRequirement(SaveRequirementRequest $request, int $documentRequirement, AuditLogger $audit): JsonResponse
    {
        $found = DocumentRequirement::query()->findOrFail($documentRequirement)->fill($request->validated());
        $audit->saveWithAudit($found, 'document_requirement.updated');

        return response()->json(['data' => self::requirement($found)]);
    }

    /** Papers already uploaded stay with their application; only the request for them ends. */
    public function destroyRequirement(int $documentRequirement, AuditLogger $audit): Response
    {
        $found = DocumentRequirement::query()->findOrFail($documentRequirement);
        $audit->record('document_requirement.deleted', $found, before: ['name' => $found->name]);
        $found->delete();

        return response()->noContent();
    }

    private function move(StepRequest $request, int $application, string $to): ApplicationResource
    {
        $this->manage->move(AdmissionApplication::query()->findOrFail($application), $to, $request->actor()->id, $request->validated('remarks'));

        return $this->show($application);
    }

    private function findDocument(int $application, int $document): StudentDocument
    {
        return AdmissionApplication::query()->findOrFail($application)->documents()->findOrFail($document);
    }

    /** @return array<string, mixed> */
    private static function requirement(DocumentRequirement $row): array
    {
        return ['id' => $row->id, 'name' => $row->name, 'from_level' => $row->from_level, 'to_level' => $row->to_level, 'is_mandatory' => $row->is_mandatory];
    }
}
