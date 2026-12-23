<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\v1\Students;

use App\Domain\Students\Models\Student;
use App\Domain\Students\Queries\RegisterReports;
use App\Http\Requests\ListRequest;
use App\Http\Requests\Students\StrengthRequest;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use App\Support\Sheets;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Class strength, and the admission and withdrawal registers (FR-RPT-2). */
class ReportController
{
    public function __construct(private readonly RegisterReports $reports) {}

    public function strength(StrengthRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->reports->strength($request->integer('session_id'))]);
    }

    public function exportStrength(StrengthRequest $request, AuditLogger $audit): BinaryFileResponse
    {
        $audit->record('report.exported', after: ['report' => 'strength']);

        return Sheets::download('class-strength.xlsx', ['Class', 'Section', 'Boys', 'Girls', 'Others', 'Total', 'Capacity'], array_map(
            static fn (array $r): array => [$r['class'], $r['section'], $r['boys'], $r['girls'], $r['others'], $r['total'], $r['capacity']], $this->reports->strength($request->integer('session_id'))));
    }

    public function register(ListRequest $request): JsonResponse
    {
        $page = $request->paginate($this->registerQuery($request), ['first_name', 'last_name', 'admission_number'], ['admitted_on', 'left_on'], $request->filter('kind') === 'left' ? '-left_on' : '-admitted_on');

        return response()->json([
            'data' => array_map(self::entry(...), $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function exportRegister(ListRequest $request, AuditLogger $audit): BinaryFileResponse
    {
        // The route asks for the right to export; what is exported has its own permission too.
        if (! $request->actor()->checkPermissionTo('admission_register.view')) {
            throw ProblemException::forbidden();
        }

        $kind = $request->filter('kind') === 'left' ? 'left' : 'admitted';
        $audit->record('report.exported', after: ['report' => $kind === 'left' ? 'withdrawal_register' : 'admission_register', 'filters' => $request->validated('filter')]);
        $students = $this->registerQuery($request)->orderBy($kind === 'left' ? 'left_on' : 'admitted_on')->orderBy('id');

        return Sheets::download($kind === 'left' ? 'withdrawal-register.xlsx' : 'admission-register.xlsx',
            ['Admission no.', 'Name', 'Date of birth', 'Gender', 'Guardian', 'Mobile', 'First class', 'Last class', 'Admitted on', 'Left on', 'Status', 'Reason for leaving'],
            (static function () use ($students): iterable {
                foreach ($students->lazy(500) as $student) {
                    yield array_values(array_diff_key(self::entry($student), ['id' => 0]));
                }
            })());
    }

    /** @return Builder<Student> */
    private function registerQuery(ListRequest $request): Builder
    {
        return $this->reports->register($request->filter('kind') ?? 'admitted', $request->filter('from'), $request->filter('to'));
    }

    /** @return array<string, string|int|null> */
    private static function entry(Student $student): array
    {
        $guardian = $student->guardians->first();
        $last = $student->enrollments->first();
        $first = $student->enrollments->last();

        return [
            'id' => $student->id, 'admission_number' => $student->admission_number, 'name' => $student->name(), 'dob' => $student->dob->toDateString(), 'gender' => $student->gender,
            'guardian' => $guardian?->name, 'mobile' => $guardian?->mobile, 'first_class' => $first?->schoolClass->name, 'last_class' => $last?->schoolClass->name,
            'admitted_on' => $student->admitted_on->toDateString(), 'left_on' => $student->left_on?->toDateString(), 'status' => $student->status, 'leaving_reason' => $student->leaving_reason,
        ];
    }
}
