<?php

declare(strict_types=1);

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Section;
use App\Domain\Attendance\Models\StudentAttendance;
use App\Domain\Attendance\Queries\AttendanceRules;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Students\Models\StudentEnrollment;
use App\Support\Sheets;
use Carbon\CarbonImmutable;

const CLASS_TEACHER = 'teacher@sunrise.test'; // of 6A
const APPROVER = 'admin@sunrise.test';

/** A Wednesday in the middle of the seeded year, whichever year that is. */
beforeEach(function () {
    $this->year = $this->inSchool($this->sunrise(), fn () => AcademicSession::query()->where('status', 'current')->firstOrFail());
    $this->day = CarbonImmutable::parse($this->year->start_date->year.'-07-01', config('erp.timezone'))->next(CarbonImmutable::WEDNESDAY)->setTime(9, 0);
    $this->travelTo($this->day);
    [$this->own, $this->other] = $this->inSchool($this->sunrise(), fn () => Section::query()->whereHas('schoolClass', fn ($q) => $q->where('numeric_level', 6))->orderBy('name')->pluck('id')->all());
    $this->places = $this->inSchool($this->sunrise(), fn () => StudentEnrollment::query()->where('section_id', $this->own)->orderBy('roll_no')->pluck('id')->all());
});

function markBody($test, array $statuses, ?CarbonImmutable $day = null): array
{
    $marks = [];

    foreach ($statuses as $index => $status) {
        $marks[] = ['enrollment_id' => $test->places[$index], 'status' => $status];
    }

    return ['section_id' => $test->own, 'date' => ($day ?? $test->day)->toDateString(), 'marks' => $marks];
}

it('lets a class teacher mark and change an open day, and logs only what was replaced', function () {
    $this->api('GET', "attendance?section_id={$this->own}&date={$this->day->toDateString()}", as: CLASS_TEACHER)->assertOk()
        ->assertJsonPath('data.state', 'open')->assertJsonPath('data.marked', false)->assertJsonPath('data.can_mark', true)->assertJsonCount(5, 'data.students');
    $this->api('PUT', 'attendance', markBody($this, ['present', 'present', 'absent', 'late', 'half_day']), as: CLASS_TEACHER)->assertOk()->assertJsonPath('data.students.2.status', 'absent');
    $this->api('PUT', 'attendance', markBody($this, ['present', 'present', 'on_leave', 'late', 'half_day']), as: CLASS_TEACHER)->assertOk()->assertJsonPath('data.students.2.status', 'on_leave');

    $this->inSchool($this->sunrise(), function () {
        $logs = AuditLog::query()->where('action', 'attendance.marked')->orderBy('id')->get();
        expect($logs)->toHaveCount(2)->and($logs[0]->after_json['changed'])->toBe(5)
            ->and($logs[1]->before_json['changed'])->toBe([$this->places[2] => 'absent'])->and($logs[1]->after_json['changed'])->toBe([$this->places[2] => 'on_leave'])
            ->and(StudentAttendance::query()->count())->toBe(5);
    });
    $overview = collect($this->api('GET', 'attendance/overview', as: APPROVER)->assertOk()->json('data.sections'));
    expect($overview)->toHaveCount(6)->and($overview->firstWhere('section_id', $this->own))->toMatchArray(['students' => 5, 'marked' => 5]);
    expect($this->api('GET', 'attendance/overview', as: CLASS_TEACHER)->json('data.sections'))->toHaveCount(1);
});

it('refuses a future day, a Sunday, a holiday, another section and a stranger in the list', function () {
    $this->api('PUT', 'attendance', markBody($this, ['present'], $this->day->addDay()), as: CLASS_TEACHER)->assertConflict()->assertJsonPath('code', 'attendance-not-a-school-day');
    $this->api('PUT', 'attendance', markBody($this, ['present'], $this->day->previous(CarbonImmutable::SUNDAY)), as: CLASS_TEACHER)->assertConflict()->assertJsonPath('code', 'attendance-not-a-school-day');
    $today = $this->day->toDateString();
    $this->api('POST', 'holidays', ['name' => 'Rain', 'starts_on' => $today, 'ends_on' => $today, 'type' => 'school'], as: APPROVER)->assertCreated();
    $this->api('PUT', 'attendance', markBody($this, ['present']), as: CLASS_TEACHER)->assertConflict()->assertJsonPath('code', 'attendance-not-a-school-day');

    $this->travelTo($this->day->addDay());
    $tomorrow = $this->day->addDay();
    $this->api('PUT', 'attendance', ['section_id' => $this->other] + markBody($this, ['present'], $tomorrow), as: CLASS_TEACHER)->assertNotFound();
    $this->api('PUT', 'attendance', ['section_id' => $this->other] + markBody($this, ['present'], $tomorrow), as: APPROVER)->assertUnprocessable()->assertJsonValidationErrors('marks');
    $this->api('PUT', 'attendance', markBody($this, ['holiday'], $tomorrow), as: CLASS_TEACHER)->assertUnprocessable();
    $this->api('PUT', 'attendance', markBody($this, ['present'], $tomorrow), as: 'owner@sunrise.test')->assertForbidden();
});

it('locks at midnight after the cut-off, on Indian time', function () {
    $this->travelTo($this->day->addDay()->setTime(23, 59, 30));
    $this->api('PUT', 'attendance', markBody($this, ['present']), as: CLASS_TEACHER)->assertOk();
    $this->travelTo($this->day->addDays(2)->setTime(0, 0, 30));
    $this->api('PUT', 'attendance', markBody($this, ['absent']), as: CLASS_TEACHER)->assertConflict()->assertJsonPath('code', 'attendance-locked');
    $this->api('GET', "attendance?section_id={$this->own}&date={$this->day->toDateString()}", as: CLASS_TEACHER)->assertJsonPath('data.state', 'locked');

    $this->api('PUT', 'school/settings', ['settings' => ['attendance.cutoff_days' => 5]], as: 'owner@sunrise.test')->assertOk();
    $this->api('PUT', 'attendance', markBody($this, ['absent']), as: CLASS_TEACHER)->assertOk();
});

it('changes a locked day only through a correction that someone else approves', function () {
    $this->api('PUT', 'attendance', markBody($this, ['absent', 'present']), as: CLASS_TEACHER)->assertOk();
    $ask = ['enrollment_id' => $this->places[0], 'date' => $this->day->toDateString(), 'status' => 'present', 'reason' => 'Came late from the bus'];
    $this->api('POST', 'attendance/corrections', $ask, as: CLASS_TEACHER)->assertConflict()->assertJsonPath('code', 'attendance-still-open');

    $this->travelTo($this->day->addDays(5));
    $this->api('POST', 'attendance/corrections', ['status' => 'absent'] + $ask, as: CLASS_TEACHER)->assertJsonValidationErrors('status');
    $first = $this->api('POST', 'attendance/corrections', $ask, as: CLASS_TEACHER)->assertCreated()->assertJsonPath('data.from_status', 'absent')->json('data.id');
    $this->api('POST', 'attendance/corrections', $ask, as: CLASS_TEACHER)->assertConflict()->assertJsonPath('code', 'correction-pending');
    $this->api('PUT', "attendance/corrections/$first", ['approve' => true], as: CLASS_TEACHER)->assertForbidden();
    $status = fn (int $place) => $this->inSchool($this->sunrise(), fn () => StudentAttendance::query()->where('enrollment_id', $place)->value('status'));
    expect($status($this->places[0]))->toBe('absent');

    $this->api('PUT', "attendance/corrections/$first", ['approve' => true], as: APPROVER)->assertOk()->assertJsonPath('data.status', 'approved');
    expect($status($this->places[0]))->toBe('present');
    $this->api('PUT', "attendance/corrections/$first", ['approve' => false, 'note' => 'x'], as: APPROVER)->assertConflict()->assertJsonPath('code', 'correction-decided');

    // Nobody approves their own request, and a refusal says why and changes nothing.
    $own = $this->api('POST', 'attendance/corrections', ['enrollment_id' => $this->places[1], 'status' => 'absent'] + $ask, as: APPROVER)->assertCreated()->json('data.id');
    $this->api('PUT', "attendance/corrections/$own", ['approve' => true], as: APPROVER)->assertConflict()->assertJsonPath('code', 'correction-own');
    $this->api('PUT', "attendance/corrections/$own", ['approve' => false], as: 'hr@sunrise.test')->assertJsonValidationErrors('note');
    $this->api('PUT', "attendance/corrections/$own", ['approve' => false, 'note' => 'Register says present'], as: 'hr@sunrise.test')->assertOk();
    expect($status($this->places[1]))->toBe('present');

    $this->inSchool($this->sunrise(), fn () => expect(AuditLog::query()->where('action', 'attendance.corrected')->firstOrFail())->before_json->toBe(['status' => 'absent'])
        ->and(AuditLog::query()->where('action', 'attendance.correction_rejected')->count())->toBe(1));
});

it('counts a month the way the school has chosen', function () {
    $statuses = ['present', 'late', 'half_day', 'absent', 'on_leave'];

    foreach ($statuses as $offset => $status) { // Wed, Thu, Fri, Sat, Mon
        $day = $offset === 4 ? $this->day->addDays(5) : $this->day->addDays($offset);
        $this->travelTo($day);
        $this->api('PUT', 'attendance', markBody($this, [$status], $day), as: CLASS_TEACHER)->assertOk();
    }

    $month = "attendance/month?section_id={$this->own}&month={$this->day->format('Y-m')}";
    $row = fn () => $this->api('GET', $month, as: CLASS_TEACHER)->assertOk()->json('data.students.0');
    expect($row()['percentage'])->toEqual(62.5); // 2.5 of 4: leave left out

    $this->api('PUT', 'school/settings', ['settings' => ['attendance.late_counts_as' => 'half_day', 'attendance.leave_counts_as' => 'absent']], as: 'owner@sunrise.test')->assertOk();
    expect($row()['percentage'])->toEqual(40) // 2 of 5
        ->and($this->api('GET', $month, as: CLASS_TEACHER)->json('data.students.1.percentage'))->toBeNull();

    $student = $row()['student_id'];
    $this->api('GET', "students/$student/attendance", as: CLASS_TEACHER)->assertOk()->assertJsonPath('data.0.percentage', 40)->assertJsonPath('data.0.months.0.counts.late', 1);

    $this->api('GET', str_replace('month?', 'month/export?', $month), as: CLASS_TEACHER)->assertForbidden();
    $file = $this->api('GET', str_replace('month?', 'month/export?', $month), as: APPROVER)->assertOk()->baseResponse->getFile()->getPathname();
    $sheet = iterator_to_array(Sheets::read($file, false), false);
    expect(array_slice($sheet[1], -6))->toBe(['1', '1', '1', '1', '1', '40']);
});

it('gives no percentage without counted days', function () {
    $this->inSchool($this->sunrise(), fn () => expect(app(AttendanceRules::class)->percentage([]))->toBeNull()
        ->and(app(AttendanceRules::class)->percentage(['on_leave' => 3]))->toBeNull()
        ->and(app(AttendanceRules::class)->percentage(['present' => 2, 'absent' => 1]))->toBe(66.7));
});

it('keeps a student who left on the days they were here', function () {
    $student = $this->inSchool($this->sunrise(), fn () => StudentEnrollment::query()->findOrFail($this->places[0])->student_id);
    $this->travelTo($this->day->addDay());
    $this->api('POST', "students/$student/leave", ['status' => 'transferred', 'left_on' => $this->day->toDateString(), 'reason' => 'Moved'], as: APPROVER)->assertOk();
    $count = fn (CarbonImmutable $day) => count($this->api('GET', "attendance?section_id={$this->own}&date={$day->toDateString()}", as: CLASS_TEACHER)->json('data.students'));
    expect($count($this->day))->toBe(5)->and($count($this->day->addDay()))->toBe(4);
});
