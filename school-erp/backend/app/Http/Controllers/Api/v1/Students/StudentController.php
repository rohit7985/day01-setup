<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Students;

use App\Domain\Academics\Models\Section;
use App\Domain\Students\Actions\AdmitStudent;
use App\Domain\Students\Actions\ManageStudent;
use App\Domain\Students\Actions\PlaceStudent;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Queries\StudentAccess;
use App\Domain\Students\Queries\StudentSearch;
use App\Domain\Students\Support\StudentSheet;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StrictRequest;
use App\Http\Requests\Students\AdmitStudentRequest;
use App\Http\Requests\Students\LeaveRequest;
use App\Http\Requests\Students\PlaceStudentRequest;
use App\Http\Requests\Students\ReturnRequest;
use App\Http\Requests\Students\UpdateStudentRequest;
use App\Http\Resources\StudentListResource;
use App\Http\Resources\StudentResource;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Sheets;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The student register. Every lookup goes through StudentAccess, so a teacher finds only their own sections. */
class StudentController
{
    public function __construct(private readonly StudentAccess $access) {}

    public function index(ListRequest $request, StudentSearch $search): AnonymousResourceCollection
    {
        $query = $search->apply($this->access->visible($request->actor()), $request)->with(['currentEnrollment.schoolClass', 'currentEnrollment.section', 'guardians']);

        return StudentListResource::collection($request->paginate($query, [], ['first_name', 'admission_number', 'admitted_on'], 'first_name'));
    }

    public function show(ListRequest $request, int $student): StudentListResource
    {
        return $this->respond($this->access->visible($request->actor())->findOrFail($student), $this->access->seesDetails($request->actor()));
    }

    public function store(AdmitStudentRequest $request, AdmitStudent $admit): JsonResponse
    {
        $student = $admit($request->safe()->except('allow_duplicate'), $request->actor()->id, $request->boolean('allow_duplicate'));

        return $this->respond($student)->response()->setStatusCode(201);
    }

    public function update(UpdateStudentRequest $request, int $student, ManageStudent $manage): StudentListResource
    {
        return $this->respond($manage->update($this->find($request, $student, 'student.update'), $request->validated()));
    }

    public function place(PlaceStudentRequest $request, int $student, PlaceStudent $place): StudentListResource
    {
        $found = $this->find($request, $student, 'student.transfer');
        $place->move($found->currentEnrollment ?? throw ProblemException::conflict('student-not-placed'), Section::query()->findOrFail($request->integer('section_id')),
            $request->validated('roll_no') === null ? null : $request->integer('roll_no'));

        return $this->respond($found);
    }

    public function leave(LeaveRequest $request, int $student, ManageStudent $manage): StudentListResource
    {
        return $this->respond($manage->leave($this->find($request, $student, 'student.deactivate'), $request->string('status')->value(),
            CarbonImmutable::parse($request->string('left_on')->value()), $request->string('reason')->value()));
    }

    public function comeBack(ReturnRequest $request, int $student, ManageStudent $manage): StudentListResource
    {
        return $this->respond($manage->comeBack($this->find($request, $student, 'student.deactivate'), Section::query()->findOrFail($request->integer('section_id')), $request->actor()->id));
    }

    public function numberSection(ListRequest $request, int $section, PlaceStudent $place): JsonResponse
    {
        return response()->json(['data' => ['numbered' => $place->numberByName(Section::query()->findOrFail($section))]]);
    }

    /** The current list, with the same filters, in the import layout. */
    public function export(ListRequest $request, StudentSearch $search, AuditLogger $audit): BinaryFileResponse
    {
        $query = $search->apply($this->access->visible($request->actor(), 'student.export'), $request)
            ->with(['currentEnrollment.schoolClass', 'currentEnrollment.section', 'guardians'])->orderBy('first_name')->orderBy('id');
        $audit->record('student.exported', after: ['students' => (clone $query)->count(), 'filters' => $request->validated('filter')]);

        return Sheets::download('students-'.now(config('erp.timezone'))->toDateString().'.xlsx', array_values(StudentSheet::COLUMNS),
            (static function () use ($query): iterable {
                foreach ($query->lazy(500) as $student) {
                    yield StudentSheet::row($student);
                }
            })());
    }

    private function find(StrictRequest $request, int $id, string $permission): Student
    {
        return $this->access->visible($request->actor(), $permission)->findOrFail($id);
    }

    private function respond(Student $student, bool $details = true): StudentListResource
    {
        $student = Student::query()->with($details ? StudentResource::relations() : ['currentEnrollment.schoolClass', 'currentEnrollment.section', 'guardians'])->findOrFail($student->id);

        return $details ? new StudentResource($student) : new StudentListResource($student);
    }
}
