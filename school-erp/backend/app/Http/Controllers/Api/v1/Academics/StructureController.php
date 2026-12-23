<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Academics;

use App\Domain\Academics\Actions\AssignTeacher;
use App\Domain\Academics\Actions\ManageClass;
use App\Domain\Academics\Actions\ManageSession;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Domain\Academics\Queries\TeacherDirectory;
use App\Http\Requests\Academics\AssignTeacherRequest;
use App\Http\Requests\Academics\CreateClassesRequest;
use App\Http\Requests\Academics\RenameClassRequest;
use App\Http\Requests\Academics\SaveSectionRequest;
use App\Http\Requests\Academics\SaveSessionRequest;
use App\Http\Requests\Academics\SetClassSubjectsRequest;
use App\Http\Requests\ListRequest;
use App\Http\Resources\AcademicSessionResource;
use App\Http\Resources\SchoolClassResource;
use App\Http\Resources\SectionResource;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Academic years, classes, sections and who teaches them (W2). */
class StructureController
{
    public function sessions(): AnonymousResourceCollection
    {
        return AcademicSessionResource::collection(AcademicSession::query()->withCount('classes')->orderByDesc('start_date')->get());
    }

    public function storeSession(SaveSessionRequest $request, ManageSession $manage): JsonResponse
    {
        $session = $manage->create($request->validated(), $request->actor()->id);

        return (new AcademicSessionResource($session->loadCount('classes')))->response()->setStatusCode(201);
    }

    public function updateSession(SaveSessionRequest $request, int $academicSession, ManageSession $manage): AcademicSessionResource
    {
        return new AcademicSessionResource($manage->update(AcademicSession::query()->findOrFail($academicSession), $request->validated())->loadCount('classes'));
    }

    public function activateSession(int $academicSession, ManageSession $manage): AcademicSessionResource
    {
        return new AcademicSessionResource($manage->activate(AcademicSession::query()->findOrFail($academicSession))->loadCount('classes'));
    }

    /** Classes of one year: filter[session], or the running year. */
    public function classes(ListRequest $request): AnonymousResourceCollection
    {
        $session = $request->filter('session');

        return SchoolClassResource::collection($this->classQuery()
            ->whereHas('academicSession', static fn (Builder $q) => $session === null
                ? $q->where('status', AcademicSession::CURRENT) : $q->whereKey((int) $session))
            ->orderBy('numeric_level')->orderBy('name')->get());
    }

    public function showClass(int $schoolClass): SchoolClassResource
    {
        return new SchoolClassResource($this->classQuery()->findOrFail($schoolClass));
    }

    public function storeClasses(CreateClassesRequest $request, ManageClass $manage): JsonResponse
    {
        $created = $manage->createMany(AcademicSession::query()->findOrFail($request->integer('academic_session_id')), $request->validated('levels'), $request->validated('sections'));

        return SchoolClassResource::collection($this->classQuery()->whereKey($created->modelKeys())->orderBy('numeric_level')->get())->response()->setStatusCode(201);
    }

    public function updateClass(RenameClassRequest $request, int $schoolClass, ManageClass $manage): SchoolClassResource
    {
        $manage->rename(SchoolClass::query()->findOrFail($schoolClass), $request->string('name')->toString());

        return $this->showClass($schoolClass);
    }

    public function destroyClass(int $schoolClass, ManageClass $manage): Response
    {
        $manage->delete(SchoolClass::query()->findOrFail($schoolClass));

        return response()->noContent();
    }

    public function setSubjects(SetClassSubjectsRequest $request, int $schoolClass, ManageClass $manage): SchoolClassResource
    {
        $manage->setSubjects(SchoolClass::query()->findOrFail($schoolClass), $request->validated('subjects'));

        return $this->showClass($schoolClass);
    }

    public function storeSection(SaveSectionRequest $request, int $schoolClass, ManageClass $manage): JsonResponse
    {
        $section = $manage->createSection(SchoolClass::query()->findOrFail($schoolClass), $request->validated());

        return $this->section($section->id)->response()->setStatusCode(201);
    }

    public function updateSection(SaveSectionRequest $request, int $section, ManageClass $manage): SectionResource
    {
        $manage->updateSection(Section::query()->findOrFail($section), $request->validated());

        return $this->section($section);
    }

    public function destroySection(int $section, ManageClass $manage): Response
    {
        $manage->deleteSection(Section::query()->findOrFail($section));

        return response()->noContent();
    }

    /** People who can be given a class or subject. */
    public function teachers(TeacherDirectory $directory): JsonResponse
    {
        return response()->json(['data' => $directory->query()->with('user:id,name')->get()
            ->map(static fn ($member): array => ['user_id' => $member->user_id, 'name' => $member->user->name])->sortBy('name')->values()]);
    }

    public function setClassTeacher(AssignTeacherRequest $request, int $section, AssignTeacher $assign): SectionResource
    {
        $assign->classTeacher(Section::query()->findOrFail($section), $request->validated('user_id'), $request->actor()->id);

        return $this->section($section);
    }

    public function addSubjectTeacher(AssignTeacherRequest $request, int $section, AssignTeacher $assign): SectionResource
    {
        $assign->subjectTeacher(Section::query()->findOrFail($section), $request->integer('subject_id'), $request->integer('user_id'), $request->actor()->id);

        return $this->section($section);
    }

    /** Subject teachers only; a class teacher is replaced through the section. */
    public function endAssignment(int $teacherAssignment, AssignTeacher $assign): Response
    {
        $assign->remove(TeacherAssignment::query()->whereNotNull('subject_id')->findOrFail($teacherAssignment));

        return response()->noContent();
    }

    private function section(int $id): SectionResource
    {
        return new SectionResource(Section::query()->with(['stream', 'teachers.user', 'teachers.subject'])->findOrFail($id));
    }

    /** @return Builder<SchoolClass> */
    private function classQuery(): Builder
    {
        return SchoolClass::query()->with(['academicSession', 'sections.stream', 'sections.teachers.user', 'sections.teachers.subject', 'classSubjects.subject']);
    }
}
