<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Attendance;

use App\Domain\Academics\Models\Section;
use App\Domain\Attendance\Actions\MarkAttendance;
use App\Domain\Attendance\Models\AttendanceCorrection;
use App\Domain\Attendance\Queries\AttendanceRules;
use App\Domain\Attendance\Queries\AttendanceSheet;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Students\Queries\StudentAccess;
use App\Http\Requests\Attendance\CorrectionRequest;
use App\Http\Requests\Attendance\DayRequest;
use App\Http\Requests\Attendance\DecisionRequest;
use App\Http\Requests\Attendance\MarkRequest;
use App\Http\Requests\Attendance\MonthRequest;
use App\Http\Requests\Attendance\OverviewRequest;
use App\Http\Requests\ListRequest;
use App\Http\Requests\StrictRequest;
use App\Http\Resources\CorrectionResource;
use App\Support\Audit\AuditLogger;
use App\Support\Sheets;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Daily attendance (W4). Teachers see their own sections; only the class teacher marks and asks for corrections. */
class AttendanceController
{
    public function __construct(private readonly StudentAccess $access, private readonly AttendanceSheet $sheet) {}

    public function overview(OverviewRequest $request): JsonResponse
    {
        $day = $request->validated('date') === null ? AttendanceRules::today() : CarbonImmutable::parse($request->string('date')->value());

        return response()->json(['data' => ['date' => $day->toDateString()] + $this->sheet->overview($day, $this->access->sections($request->actor(), 'attendance.view'))]);
    }

    public function day(DayRequest $request): JsonResponse
    {
        $section = $this->section($request, 'attendance.view');
        $own = $request->actor()->checkPermissionTo('attendance.mark') ? $this->access->sections($request->actor(), 'attendance.mark', classTeacherOnly: true) : [];

        return response()->json(['data' => $this->sheet->day($section, CarbonImmutable::parse($request->string('date')->value())) + [
            'can_mark' => $own === null || in_array($section->id, $own, true),
        ]]);
    }

    public function mark(MarkRequest $request, MarkAttendance $attendance): JsonResponse
    {
        $section = $this->section($request, 'attendance.mark', classTeacherOnly: true);
        $day = CarbonImmutable::parse($request->string('date')->value());
        $attendance->mark($section, $day, $request->marks(), $request->actor()->id);

        return response()->json(['data' => $this->sheet->day($section, $day) + ['can_mark' => true]]);
    }

    public function month(MonthRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->sheet->month($this->section($request, 'attendance.view'), CarbonImmutable::parse($request->string('month')->value().'-01'))]);
    }

    public function exportMonth(MonthRequest $request, AuditLogger $audit): BinaryFileResponse
    {
        $section = $this->section($request, 'attendance.export');
        $month = $request->string('month')->value();
        $report = $this->sheet->month($section, CarbonImmutable::parse($month.'-01'));
        $audit->record('attendance.exported', $section, after: ['month' => $month]);
        $letters = ['present' => 'P', 'absent' => 'A', 'late' => 'L', 'half_day' => 'H', 'on_leave' => 'OL'];
        $rows = array_map(static function (array $row) use ($report, $letters): array {
            [$marks, $counts] = [(array) $row['marks'], (array) $row['counts']];

            return [$row['roll_no'], $row['name'], ...array_map(static fn (string $day): string => isset($marks[$day]) ? $letters[$marks[$day]] : '', $report['days']),
                ...array_map(static fn (string $status): int => $counts[$status] ?? 0, array_keys($letters)), $row['percentage']];
        }, $report['students']);

        return Sheets::download("attendance-{$section->schoolClass->numeric_level}{$section->id}-$month.xlsx",
            ['Roll no.', 'Name', ...array_map(static fn (string $day): string => substr($day, 8), $report['days']), 'Present (P)', 'Absent (A)', 'Late (L)', 'Half day (H)', 'On leave (OL)', 'Attendance %'], $rows);
    }

    /** Each year the student has been here, newest first. */
    public function student(ListRequest $request, int $student): JsonResponse
    {
        $rows = $this->access->visible($request->actor(), 'attendance.view')->findOrFail($student)->enrollments()->with(['academicSession', 'section.schoolClass'])->get();

        return response()->json(['data' => $rows->map(fn (StudentEnrollment $row): array => [
            'enrollment_id' => $row->id, 'session' => $row->academicSession->name, 'class' => $row->section->schoolClass->name.' '.$row->section->name,
        ] + $this->sheet->student($row))->all()]);
    }

    public function corrections(ListRequest $request): AnonymousResourceCollection
    {
        $sections = $this->access->sections($request->actor(), 'attendance.view');
        $query = AttendanceCorrection::query()->with(CorrectionResource::RELATIONS)
            ->when($request->filter('status'), static fn ($q, $status) => $q->where('status', $status))
            ->when($sections !== null, static fn ($q) => $q->whereHas('enrollment', static fn ($e) => $e->whereIn('section_id', $sections ?? [])));

        return CorrectionResource::collection($request->paginate($query));
    }

    public function requestCorrection(CorrectionRequest $request, MarkAttendance $attendance): JsonResponse
    {
        $sections = $this->access->sections($request->actor(), 'attendance.correct', classTeacherOnly: true);
        $enrollment = StudentEnrollment::query()->when($sections !== null, static fn ($q) => $q->whereIn('section_id', $sections ?? []))->findOrFail($request->integer('enrollment_id'));
        $correction = $attendance->requestCorrection($enrollment, CarbonImmutable::parse($request->string('date')->value()), $request->string('status')->value(),
            $request->string('reason')->value(), $request->actor()->id);

        return (new CorrectionResource($correction->load(CorrectionResource::RELATIONS)))->response()->setStatusCode(201);
    }

    public function decide(DecisionRequest $request, int $correction, MarkAttendance $attendance): CorrectionResource
    {
        $decided = $attendance->decide(AttendanceCorrection::query()->findOrFail($correction), $request->boolean('approve'), $request->validated('note'), $request->actor()->id);

        return new CorrectionResource($decided->load(CorrectionResource::RELATIONS));
    }

    private function section(StrictRequest $request, string $permission, bool $classTeacherOnly = false): Section
    {
        $own = $this->access->sections($request->actor(), $permission, $classTeacherOnly);

        return Section::query()->with('schoolClass.academicSession')->when($own !== null, static fn ($q) => $q->whereIn('id', $own ?? []))->findOrFail($request->integer('section_id'));
    }
}
