<?php

declare(strict_types=1);

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Section;
use App\Domain\Admissions\Models\AdmissionEvent;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Students\Models\Student;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const FRONT_OFFICE = 'admin@sunrise.test';

function runningYear($test): AcademicSession
{
    return $test->inSchool($test->sunrise(), fn () => AcademicSession::query()->where('status', 'current')->firstOrFail());
}

function sectionOf($test, int $level, string $name = 'A'): int
{
    return $test->inSchool($test->sunrise(), fn () => Section::query()->where('name', $name)->whereHas('schoolClass', fn ($q) => $q->where('numeric_level', $level))->firstOrFail()->id);
}

function applicant($test, array $changes = []): array
{
    return $changes + [
        'academic_session_id' => runningYear($test)->id, 'class_level' => 6, 'first_name' => 'Tara', 'last_name' => 'Mishra', 'dob' => '2015-02-03', 'gender' => 'female',
        'guardian_name' => 'Rekha Mishra', 'guardian_relation' => 'mother', 'mobile' => '9000011111', 'city' => 'Jaunpur',
    ];
}

function step($test, int $id, string $step, array $data = [], string $as = FRONT_OFFICE)
{
    return $test->api('POST', "applications/$id/$step", $data, as: $as);
}

it('takes a family from an enquiry to a student on the register', function () {
    Storage::fake('local');
    $this->api('POST', 'document-requirements', ['name' => 'Birth certificate', 'from_level' => 1, 'to_level' => 8, 'is_mandatory' => true], as: FRONT_OFFICE)->assertCreated();
    $this->api('POST', 'document-requirements', ['name' => 'Class 8 marksheet', 'from_level' => 9, 'to_level' => 12, 'is_mandatory' => true], as: FRONT_OFFICE)->assertCreated();

    $enquiry = $this->api('POST', 'enquiries', [
        'academic_session_id' => runningYear($this)->id, 'class_level' => 6, 'source' => 'walk_in', 'child_name' => 'Tara Mishra', 'guardian_name' => 'Rekha Mishra', 'mobile' => '9000011111', 'follow_up_on' => '2020-01-01',
    ], as: FRONT_OFFICE)->assertCreated()->json('data');
    $this->api('GET', 'enquiries?filter[due]=1', as: FRONT_OFFICE)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $enquiry['id']);

    $application = $this->api('POST', "enquiries/{$enquiry['id']}/application", applicant($this), as: FRONT_OFFICE)->assertCreated()->assertJsonPath('data.status', 'draft')->json('data');
    $this->api('GET', 'enquiries?filter[due]=1', as: FRONT_OFFICE)->assertJsonCount(0, 'data');
    $this->api('PATCH', "enquiries/{$enquiry['id']}", ['notes' => 'late'], as: FRONT_OFFICE)->assertConflict()->assertJsonPath('code', 'enquiry-converted');
    expect($application['application_no'])->toStartWith('APP-')->and(array_column($application['requirements'], 'name'))->toBe(['Birth certificate']);

    $id = $application['id'];
    step($this, $id, 'submit')->assertOk()->assertJsonPath('data.next', ['verified', 'rejected', 'withdrawn']);
    step($this, $id, 'verify')->assertConflict()->assertJsonPath('code', 'documents-missing')->assertJsonPath('detail', fn ($text) => str_contains($text, 'Birth certificate'));

    // Uploading is not enough: someone has to look at the paper.
    $paper = $this->api('POST', "applications/$id/documents", [
        'title' => 'Birth certificate', 'requirement_id' => $application['requirements'][0]['id'], 'file' => UploadedFile::fake()->image('birth.jpg', 300, 300),
    ], as: FRONT_OFFICE)->assertCreated()->json('data');
    step($this, $id, 'verify')->assertConflict();
    $this->api('PATCH', "applications/$id/documents/{$paper['id']}", ['verified' => true], as: FRONT_OFFICE)->assertOk();
    $this->api('GET', "applications/$id/documents/{$paper['id']}", as: FRONT_OFFICE)->assertOk();
    step($this, $id, 'verify')->assertOk()->assertJsonPath('data.status', 'verified');
    $this->api('PATCH', "applications/$id", ['class_level' => 7], as: FRONT_OFFICE)->assertJsonValidationErrors('class_level');

    step($this, $id, 'enrol', ['section_id' => sectionOf($this, 6)])->assertConflict()->assertJsonPath('code', 'application-step');
    step($this, $id, 'approve')->assertOk();
    $this->api('PATCH', "applications/$id", ['first_name' => 'Other'], as: FRONT_OFFICE)->assertConflict()->assertJsonPath('code', 'application-decided');
    step($this, $id, 'enrol', ['section_id' => sectionOf($this, 7)])->assertJsonValidationErrors('section_id');
    $done = step($this, $id, 'enrol', ['section_id' => sectionOf($this, 6), 'consents' => ['school_record']])->assertOk()->assertJsonPath('data.status', 'enrolled')->json('data');

    $student = $this->api('GET', "students/{$done['student_id']}", as: FRONT_OFFICE)->assertOk()->json('data');
    expect($student['name'])->toBe('Tara Mishra')->and($student['class'])->toBe('Class 6')->and($student['guardians'][0]['name'])->toBe('Rekha Mishra')
        ->and(array_column($this->api('GET', "students/{$student['id']}/documents", as: FRONT_OFFICE)->json('data'), 'title'))->toBe(['Birth certificate'])
        ->and(array_column($done['events'], 'to'))->toBe(['draft', 'submitted', 'verified', 'approved', 'enrolled']);
    step($this, $id, 'enrol', ['section_id' => sectionOf($this, 6)])->assertConflict();
});

it('leaves nothing behind when enrolling fails half way', function () {
    $id = $this->api('POST', 'applications', applicant($this), as: FRONT_OFFICE)->assertCreated()->json('data.id');

    foreach (['submit', 'verify', 'approve'] as $step) {
        step($this, $id, $step)->assertOk();
    }

    $count = fn () => $this->inSchool($this->sunrise(), fn () => Student::query()->count());
    $before = $count();
    step($this, $id, 'enrol', ['section_id' => sectionOf($this, 6), 'roll_no' => 1])->assertUnprocessable(); // number 1 is taken
    expect($count())->toBe($before);
    $this->api('GET', "applications/$id", as: FRONT_OFFICE)->assertJsonPath('data.status', 'approved')->assertJsonPath('data.student_id', null);
});

it('asks for a test or interview only when the school wants one', function () {
    $id = $this->api('POST', 'applications', applicant($this), as: FRONT_OFFICE)->json('data.id');
    step($this, $id, 'submit')->assertOk();
    step($this, $id, 'verify')->assertOk()->assertJsonPath('data.next', ['approved', 'rejected', 'withdrawn']);
    step($this, $id, 'assess')->assertConflict();

    $this->api('PUT', 'school/settings', ['settings' => ['admissions.assessment' => true]], as: 'owner@sunrise.test')->assertOk();
    step($this, $id, 'approve')->assertConflict()->assertJsonPath('code', 'application-step');
    step($this, $id, 'assess', ['remarks' => 'Reads well'])->assertOk();
    step($this, $id, 'approve')->assertOk();
});

it('needs a reason to refuse, and keeps the history unchangeable', function () {
    $id = $this->api('POST', 'applications', applicant($this), as: FRONT_OFFICE)->json('data.id');
    step($this, $id, 'submit')->assertOk();
    step($this, $id, 'reject')->assertJsonValidationErrors('remarks');
    step($this, $id, 'reject', ['remarks' => 'No seat left'])->assertOk()->assertJsonPath('data.decision_reason', 'No seat left')->assertJsonPath('data.next', []);

    $this->inSchool($this->sunrise(), function () use ($id) {
        $event = AdmissionEvent::query()->where('application_id', $id)->latest('id')->firstOrFail();
        expect(fn () => $event->update(['remarks' => 'x']))->toThrow(LogicException::class)->and(fn () => $event->delete())->toThrow(LogicException::class);
        $log = AuditLog::query()->where('action', 'like', 'application.%')->get()->toJson();
        expect($log)->not->toContain('Tara')->not->toContain('9000011111');
    });
});

it('lets the front desk hand over an enquiry without opening applications', function () {
    $user = $this->user('teacher@sunrise.test');
    $this->api('PUT', 'members/'.$this->membership($user->email, $this->sunrise())->id.'/roles', ['role_ids' => [$this->role($this->sunrise(), 'receptionist')->id]], as: 'owner@sunrise.test')->assertOk();
    $enquiry = $this->api('POST', 'enquiries', ['academic_session_id' => runningYear($this)->id, 'class_level' => 6, 'source' => 'phone', 'child_name' => 'T', 'guardian_name' => 'R', 'mobile' => '9000011111'], as: $user->email)->assertCreated()->json('data.id');
    $id = $this->api('POST', "enquiries/$enquiry/application", applicant($this), as: $user->email)->assertCreated()->json('data.id');

    $this->api('GET', 'applications', as: $user->email)->assertForbidden();
    step($this, $id, 'submit', as: $user->email)->assertForbidden();
    step($this, $id, 'approve', as: $user->email)->assertForbidden();
});
