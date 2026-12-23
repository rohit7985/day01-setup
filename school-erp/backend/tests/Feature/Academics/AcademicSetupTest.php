<?php

declare(strict_types=1);

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Models\Stream;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Domain\Academics\Queries\SchoolCalendar;
use App\Domain\Platform\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;

const ADMIN = 'admin@sunrise.test';

/** Next year, copied from the running one. */
function nextYear($test): int
{
    return $test->api('POST', 'academic-sessions', [
        'name' => 'Next', 'start_date' => '2040-04-01', 'end_date' => '2041-03-31', 'copy_from' => $test->inSchool($test->sunrise(), fn () => AcademicSession::query()->firstOrFail()->id),
    ], as: ADMIN)->assertCreated()->json('data.id');
}

$classes = fn ($test, ?int $session = null) => $test->api('GET', 'classes'.($session ? "?filter[session]=$session" : ''), as: ADMIN)->assertOk()->json('data');

it('copies classes, sections and subjects into a new year, but not teachers', function () use ($classes) {
    $copy = $classes($this, nextYear($this));
    expect(array_column($copy, 'name'))->toBe(['Class 6', 'Class 7', 'Class 8'])
        ->and(array_column($copy[0]['sections'], 'name'))->toBe(['A', 'B'])
        ->and($copy[0]['subjects'])->toHaveCount(4)
        ->and($copy[0]['sections'][0]['teachers'])->toBe([])
        ->and($classes($this)[0]['sections'][0]['teachers'][0]['name'])->toBe('Amit Yadav');
});

it('starts a year, closes the one before, and then refuses every change to it', function () use ($classes) {
    $old = $classes($this)[0];
    $next = nextYear($this);
    $this->api('POST', "academic-sessions/$next/activate", as: ADMIN)->assertOk()->assertJsonPath('data.status', 'current');

    $this->inSchool($this->sunrise(), function () use ($old) {
        expect(AcademicSession::query()->where('status', 'current')->count())->toBe(1)
            ->and(AcademicSession::query()->find($old['academic_session_id'])->status)->toBe('closed')
            ->and(AuditLog::query()->whereIn('action', ['academic_session.started', 'academic_session.closed'])->where('created_at', '>=', now()->subMinute())->count())->toBeGreaterThanOrEqual(2);
    });

    [$section, $subject] = [$old['sections'][0]['id'], $old['subjects'][0]['subject_id']];

    foreach ([
        ['PATCH', "academic-sessions/{$old['academic_session_id']}", ['name' => 'Changed']],
        ['POST', 'classes', ['academic_session_id' => $old['academic_session_id'], 'levels' => [1], 'sections' => ['A']]],
        ['PATCH', "classes/{$old['id']}", ['name' => 'Changed']],
        ['DELETE', "classes/{$old['id']}", []],
        ['PUT', "classes/{$old['id']}/subjects", ['subjects' => []]],
        ['POST', "classes/{$old['id']}/sections", ['name' => 'Z']],
        ['PATCH', "sections/$section", ['name' => 'Z']],
        ['DELETE', "sections/$section", []],
        ['PUT', "sections/$section/class-teacher", ['user_id' => null]],
        ['POST', "sections/$section/teachers", ['user_id' => $this->user('teacher@sunrise.test')->id, 'subject_id' => $subject]],
    ] as [$method, $uri, $body]) {
        $this->api($method, $uri, $body, as: ADMIN)->assertStatus(409)->assertJsonPath('code', 'session-closed');
    }

    $this->api('POST', "academic-sessions/{$old['academic_session_id']}/activate", as: ADMIN)->assertStatus(409)->assertJsonPath('code', 'session-not-draft');
});

it('refuses overlapping years, a year that ends before it starts, and starting an empty year', function () {
    $current = $this->inSchool($this->sunrise(), fn () => AcademicSession::query()->firstOrFail());
    $this->api('POST', 'academic-sessions', ['name' => 'Clash', 'start_date' => $current->end_date->toDateString(), 'end_date' => $current->end_date->addYear()->toDateString()], as: ADMIN)
        ->assertStatus(422)->assertJsonValidationErrorFor('start_date');
    $this->api('PATCH', "academic-sessions/{$current->id}", ['end_date' => $current->start_date->subDay()->toDateString()], as: ADMIN)->assertJsonValidationErrorFor('end_date');

    $empty = $this->api('POST', 'academic-sessions', ['name' => 'Empty', 'start_date' => '2050-04-01', 'end_date' => '2051-03-31'], as: ADMIN)->json('data.id');
    $this->api('POST', "academic-sessions/$empty/activate", as: ADMIN)->assertJsonPath('code', 'session-without-classes');
});

it('lets the database itself refuse a second running year', function () {
    $this->inSchool($this->sunrise(), fn () => expect(fn () => AcademicSession::query()->create([
        'name' => 'Second', 'start_date' => '2050-04-01', 'end_date' => '2051-03-31', 'status' => 'current',
    ]))->toThrow(UniqueConstraintViolationException::class));
});

it('adds several classes at once, and names the ones that already exist', function () use ($classes) {
    $session = $classes($this)[0]['academic_session_id'];
    $this->api('POST', 'classes', ['academic_session_id' => $session, 'levels' => [1, 6], 'sections' => ['A']], as: ADMIN)
        ->assertStatus(422)->assertJsonPath('errors.levels.0', 'Already in this year: Class 6.');
    $this->api('POST', 'classes', ['academic_session_id' => $session, 'levels' => [2, 1], 'sections' => ['A', 'B']], as: ADMIN)
        ->assertCreated()->assertJsonPath('data.0.name', 'Class 1')->assertJsonCount(2, 'data.0.sections');
    $this->api('POST', 'classes', ['academic_session_id' => $session, 'levels' => [13], 'sections' => ['A']], as: ADMIN)->assertStatus(422);
});

it('keeps a class that has sections, and a section that has had a teacher or students', function () use ($classes) {
    $class = $classes($this)[0];
    $this->api('DELETE', "classes/{$class['id']}", as: ADMIN)->assertJsonPath('code', 'class-in-use');
    $this->api('DELETE', "sections/{$class['sections'][0]['id']}", as: ADMIN)->assertJsonPath('code', 'section-in-use');
    $this->api('DELETE', "sections/{$class['sections'][1]['id']}", as: ADMIN)->assertJsonPath('code', 'section-in-use'); // has students
    $unused = $this->api('POST', "classes/{$class['id']}/sections", ['name' => 'C'], as: ADMIN)->assertCreated()->json('data.id');
    $this->api('DELETE', "sections/$unused", as: ADMIN)->assertNoContent();
    $this->api('PATCH', "sections/{$class['sections'][0]['id']}", ['capacity' => 40, 'room' => '12'], as: ADMIN)->assertOk()->assertJsonPath('data.capacity', 40);
});

it('replaces a class teacher and keeps the history', function () use ($classes) {
    $section = $classes($this)[0]['sections'][0]['id'];
    $new = $this->user('shared@demo.test')->id;
    $this->api('PUT', "sections/$section/class-teacher", ['user_id' => $new], as: ADMIN)->assertOk()
        ->assertJsonCount(1, 'data.teachers')->assertJsonPath('data.teachers.0.user_id', $new);

    $this->inSchool($this->sunrise(), fn () => expect(TeacherAssignment::query()->where('section_id', $section)->count())->toBe(2)
        ->and(TeacherAssignment::query()->where('section_id', $section)->whereNotNull('to_date')->value('user_id'))->toBe($this->user('teacher@sunrise.test')->id));

    $this->api('PUT', "sections/$section/class-teacher", ['user_id' => null], as: ADMIN)->assertJsonCount(0, 'data.teachers');
});

it('assigns only staff of this school, and only to subjects the section has', function () use ($classes) {
    $class = $classes($this)[0];
    $section = $class['sections'][0]['id'];
    $subject = $class['subjects'][0]['subject_id'];
    $post = fn (string $email, int $id) => $this->api('POST', "sections/$section/teachers", ['user_id' => $this->user($email)->id, 'subject_id' => $id], as: ADMIN);

    $post('parent@sunrise.test', $subject)->assertJsonValidationErrorFor('user_id');
    $post('teacher@greenvalley.test', $subject)->assertJsonValidationErrorFor('user_id');
    $post('teacher@sunrise.test', $this->inSchool($this->greenValley(), fn () => Subject::query()->firstOrFail()->id))->assertJsonValidationErrorFor('subject_id');

    $post('teacher@sunrise.test', $subject)->assertOk();
    $teachers = $post('teacher@sunrise.test', $subject)->assertOk()->assertJsonCount(2, 'data.teachers')->json('data.teachers'); // repeating it adds nothing

    // The subject stays while someone teaches it.
    $this->api('PUT', "classes/{$class['id']}/subjects", ['subjects' => []], as: ADMIN)->assertJsonPath('code', 'subject-has-teacher');
    $this->api('DELETE', "teacher-assignments/{$teachers[1]['id']}", as: ADMIN)->assertNoContent();
    $this->api('DELETE', "teacher-assignments/{$teachers[0]['id']}", as: ADMIN)->assertNotFound(); // class teacher: replaced, not removed here
    $this->api('PUT', "classes/{$class['id']}/subjects", ['subjects' => []], as: ADMIN)->assertOk()->assertJsonCount(0, 'data.subjects');
});

it('gives a stream its own subjects', function () use ($classes) {
    $class = $classes($this)[0];
    $stream = $this->api('POST', 'streams', ['name' => 'Commerce'], as: ADMIN)->assertCreated()->json('data.id');
    $row = ['subject_id' => $class['subjects'][0]['subject_id'], 'stream_id' => $stream, 'is_compulsory' => false];
    $this->api('PUT', "classes/{$class['id']}/subjects", ['subjects' => [$row, $row]], as: ADMIN)->assertJsonValidationErrorFor('subjects');
    $this->api('PUT', "classes/{$class['id']}/subjects", ['subjects' => [$row]], as: ADMIN)->assertOk()->assertJsonPath('data.subjects.0.is_compulsory', false);
    $this->api('DELETE', "streams/$stream", as: ADMIN)->assertJsonPath('code', 'item-in-use');

    // Section A follows no stream, so it does not have this subject.
    $this->api('POST', "sections/{$class['sections'][0]['id']}/teachers", ['user_id' => $this->user('teacher@sunrise.test')->id, 'subject_id' => $row['subject_id']], as: ADMIN)->assertJsonValidationErrorFor('subject_id');
    $foreign = $this->inSchool($this->greenValley(), fn () => Stream::query()->create(['name' => 'Commerce'])->id);
    $this->api('PATCH', "sections/{$class['sections'][0]['id']}", ['stream_id' => $foreign], as: ADMIN)->assertJsonValidationErrorFor('stream_id');
});

it('manages subjects, and refuses to delete one a class uses', function () use ($classes) {
    $this->api('POST', 'subjects', ['name' => 'english'], as: ADMIN)->assertJsonValidationErrorFor('name');
    $id = $this->api('POST', 'subjects', ['name' => 'Sanskrit', 'code' => 'SAN', 'group_name' => 'Languages'], as: ADMIN)->assertCreated()->json('data.id');
    $this->api('PATCH', "subjects/$id", ['code' => 'SKT'], as: ADMIN)->assertJsonPath('data.code', 'SKT')->assertJsonPath('data.name', 'Sanskrit');
    $this->api('DELETE', "subjects/$id", as: ADMIN)->assertNoContent();
    $this->api('DELETE', 'subjects/'.$classes($this)[0]['subjects'][0]['subject_id'], as: ADMIN)->assertJsonPath('code', 'item-in-use');
});

it('works out open days from the week, holidays, optional holidays and extra working days', function () {
    // 1 June 2026 is a Monday.
    foreach ([['Local fair', '2026-06-02', '2026-06-03', 'school'], ['Optional day', '2026-06-04', '2026-06-04', 'optional'], ['Sunday class', '2026-06-07', '2026-06-07', 'working_day']] as [$name, $from, $to, $type]) {
        $this->api('POST', 'holidays', ['name' => $name, 'starts_on' => $from, 'ends_on' => $to, 'type' => $type], as: ADMIN)->assertCreated();
    }

    $this->inSchool($this->sunrise(), fn () => expect(app(SchoolCalendar::class)->openDays(CarbonImmutable::parse('2026-06-01'), CarbonImmutable::parse('2026-06-08')))
        ->toBe(['2026-06-01', '2026-06-04', '2026-06-05', '2026-06-06', '2026-06-07', '2026-06-08']));
    $this->inSchool($this->greenValley(), fn () => expect(app(SchoolCalendar::class)->isOpen(CarbonImmutable::parse('2026-06-02')))->toBeTrue());

    $this->api('POST', 'holidays', ['name' => 'Backwards', 'starts_on' => '2026-06-05', 'ends_on' => '2026-06-04', 'type' => 'school'], as: ADMIN)->assertJsonValidationErrorFor('ends_on');
    $this->api('GET', 'holidays?filter[from]=2026-06-03&filter[to]=2026-06-04', as: ADMIN)->assertJsonCount(2, 'data');
});

it('lets teachers look but not change, and keeps parents out', function () use ($classes) {
    $class = $classes($this)[0];
    $this->api('GET', 'classes', as: 'teacher@sunrise.test')->assertOk();
    $this->api('GET', 'classes', as: 'parent@sunrise.test')->assertForbidden();
    $this->api('POST', 'subjects', ['name' => 'Art'], as: 'teacher@sunrise.test')->assertForbidden();
    $this->api('PUT', "sections/{$class['sections'][0]['id']}/class-teacher", ['user_id' => null], as: 'teacher@sunrise.test')->assertForbidden();
});
