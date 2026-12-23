<?php

declare(strict_types=1);

use App\Domain\Academics\Actions\ManageClass;
use App\Domain\Academics\Actions\ManageSession;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Support\Sheets;

const PRINCIPAL = 'principal@sunrise.test';

beforeEach(function () {
    $this->inSchool($this->sunrise(), function () {
        $this->from = AcademicSession::query()->where('status', 'current')->firstOrFail();
        $next = $this->from->start_date->year + 1;
        $this->to = app(ManageSession::class)->create(['name' => "$next-".substr((string) ($next + 1), 2), 'start_date' => "$next-04-01", 'end_date' => ($next + 1).'-03-31'], 1);
        app(ManageClass::class)->createMany($this->to, [6, 7, 8], ['A', 'B']);
        $this->class = SchoolClass::query()->where('academic_session_id', $this->from->id)->where('numeric_level', 6)->firstOrFail();
    });
    $this->uri = "promotions?class_id={$this->class->id}&to_session_id={$this->to->id}";
});

/** Everything stored about the running year's places, for comparing before and after. */
function history($test): array
{
    return $test->inSchool($test->sunrise(), fn () => StudentEnrollment::query()->where('academic_session_id', $test->from->id)->orderBy('id')->toBase()->get()->map(fn ($row) => (array) $row)->all());
}

it('moves a class up without touching last year\'s rows', function () {
    $before = history($this);
    $plan = $this->api('GET', $this->uri, as: PRINCIPAL)->assertOk()->json('data');
    expect($plan['students'])->toHaveCount(10)->and(array_unique(array_column($plan['students'], 'action')))->toBe(['promote'])
        ->and(array_column($plan['sections'], 'name'))->toBe(['Class 6 A', 'Class 6 B', 'Class 7 A', 'Class 7 B']);
    $this->inSchool($this->sunrise(), fn () => expect(StudentEnrollment::query()->where('academic_session_id', $this->to->id)->count())->toBe(0)); // looking changes nothing

    $rows = array_map(fn ($s) => ['enrollment_id' => $s['enrollment_id'], 'action' => $s['action'], 'section_id' => $s['section_id']], $plan['students']);
    $rows[0] = ['enrollment_id' => $rows[0]['enrollment_id'], 'action' => 'retain', 'section_id' => $plan['sections'][0]['id']];
    $rows[1] = ['enrollment_id' => $rows[1]['enrollment_id'], 'action' => 'skip'];
    $body = ['class_id' => $this->class->id, 'to_session_id' => $this->to->id, 'rows' => $rows];
    $this->api('POST', 'promotions', $body, as: PRINCIPAL)->assertOk()->assertJsonPath('data', ['promoted' => 8, 'retained' => 1, 'graduated' => 0, 'skipped' => 1]);

    expect(history($this))->toBe($before);
    $this->inSchool($this->sunrise(), function () use ($rows) {
        $new = StudentEnrollment::query()->where('promoted_from_id', $rows[2]['enrollment_id'])->firstOrFail();
        expect($new->entry_type)->toBe('promoted')->and($new->roll_no)->toBeNull()->and($new->starts_on->toDateString())->toBe($this->to->start_date->toDateString());
    });

    // Running it again finds only the one that was skipped, and nobody gets two places.
    $this->api('GET', $this->uri, as: PRINCIPAL)->assertJsonCount(1, 'data.students');
    $this->api('POST', 'promotions', $body, as: PRINCIPAL)->assertUnprocessable();
});

it('refuses a wrong section or an earlier year, and then changes nothing', function () {
    $plan = $this->api('GET', $this->uri, as: PRINCIPAL)->json('data');
    [$first, $second] = $plan['students'];
    $body = fn (int $section) => ['class_id' => $this->class->id, 'to_session_id' => $this->to->id, 'rows' => [
        ['enrollment_id' => $first['enrollment_id'], 'action' => 'promote', 'section_id' => $first['section_id']],
        ['enrollment_id' => $second['enrollment_id'], 'action' => 'promote', 'section_id' => $section],
    ]];
    $current = $this->inSchool($this->sunrise(), fn () => Section::query()->where('class_id', $this->class->id)->firstOrFail()->id);

    foreach ([$plan['sections'][0]['id'], $current] as $section) { // Class 6 of next year; Class 6 of this year
        $this->api('POST', 'promotions', $body($section), as: PRINCIPAL)->assertUnprocessable()->assertJsonValidationErrors('rows.1.section_id');
    }

    $this->inSchool($this->sunrise(), fn () => expect(StudentEnrollment::query()->where('academic_session_id', $this->to->id)->count())->toBe(0));
    $this->api('GET', "promotions?class_id={$this->class->id}&to_session_id={$this->from->id}", as: PRINCIPAL)->assertJsonValidationErrors('to_session_id');
    $this->api('GET', $this->uri, as: 'teacher@sunrise.test')->assertForbidden();
});

it('lets the last class finish school', function () {
    $student = $this->api('GET', $this->uri, as: PRINCIPAL)->json('data.students.0');
    $before = history($this);
    $this->api('POST', 'promotions', ['class_id' => $this->class->id, 'to_session_id' => $this->to->id, 'rows' => [['enrollment_id' => $student['enrollment_id'], 'action' => 'graduate']]], as: PRINCIPAL)
        ->assertOk()->assertJsonPath('data.graduated', 1);
    $this->inSchool($this->sunrise(), function () use ($student) {
        $found = Student::query()->where('admission_number', $student['admission_number'])->firstOrFail();
        expect($found->status)->toBe('graduated')->and($found->left_on->toDateString())->toBe($this->from->end_date->toDateString());
    });
    expect(history($this))->toBe($before);
});

it('counts strength and keeps the registers of who came and who left', function () {
    $rows = $this->api('GET', "reports/strength?session_id={$this->from->id}", as: PRINCIPAL)->assertOk()->json('data');
    expect($rows)->toHaveCount(6)->and(array_sum(array_column($rows, 'total')))->toBe(30)->and($rows[0]['boys'] + $rows[0]['girls'])->toBe(5);

    $this->api('GET', 'reports/register?filter[kind]=admitted', as: 'admin@sunrise.test')->assertOk()->assertJsonPath('meta.total', 30)->assertJsonPath('data.0.last_class', fn ($c) => str_starts_with($c, 'Class '));
    $id = $this->inSchool($this->sunrise(), fn () => Student::query()->firstOrFail()->id);
    $today = now(config('erp.timezone'))->toDateString();
    $this->api('POST', "students/$id/leave", ['status' => 'transferred', 'left_on' => $today, 'reason' => 'Moved to Lucknow'], as: 'admin@sunrise.test')->assertOk();
    $this->api('GET', "reports/register?filter[kind]=left&filter[from]=$today", as: 'admin@sunrise.test')->assertJsonCount(1, 'data')->assertJsonPath('data.0.leaving_reason', 'Moved to Lucknow');

    $file = $this->api('GET', 'reports/register/export?filter[kind]=left', as: 'admin@sunrise.test')->assertOk()->baseResponse->getFile()->getPathname();
    expect(iterator_to_array(Sheets::read($file, false), false))->toHaveCount(2);
    $this->api('GET', "reports/strength/export?session_id={$this->from->id}", as: 'admin@sunrise.test')->assertOk();
    $this->api('GET', 'reports/register', as: 'teacher@sunrise.test')->assertForbidden();
});

it('shows each person their own dashboard blocks', function () {
    $admin = $this->api('GET', 'dashboard', as: 'admin@sunrise.test')->assertOk()->json('data');
    expect($admin['students'])->toBe(30)->and($admin['attendance']['sections'])->toHaveCount(6)->and($admin)->toHaveKeys(['applications', 'follow_ups', 'corrections']);

    $teacher = $this->api('GET', 'dashboard', as: 'teacher@sunrise.test')->assertOk()->json('data');
    expect($teacher['students'])->toBe(5)->and($teacher['attendance']['sections'])->toHaveCount(1)->and($teacher)->not->toHaveKeys(['applications', 'follow_ups', 'corrections', 'members']);
    expect($this->api('GET', 'dashboard', as: 'parent@sunrise.test')->assertOk()->json('data'))->toBe([]);
});
