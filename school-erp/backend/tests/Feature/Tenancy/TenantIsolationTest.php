<?php

declare(strict_types=1);

use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Holiday;
use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Academics\Models\Section;
use App\Domain\Academics\Models\Stream;
use App\Domain\Academics\Models\Subject;
use App\Domain\Academics\Models\TeacherAssignment;
use App\Domain\Admissions\Models\AdmissionApplication;
use App\Domain\Admissions\Models\AdmissionEnquiry;
use App\Domain\Admissions\Models\DocumentRequirement;
use App\Domain\Attendance\Models\AttendanceCorrection;
use App\Domain\Identity\Jobs\SendInvitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Platform\Models\SupportTicket;
use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentDocument;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Students\Models\StudentImport;
use App\Domain\Tenancy\Models\SchoolBranch;
use App\Domain\Tenancy\Models\SchoolSetting;
use App\Domain\Tenancy\Queries\SchoolSettings;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DemoSchoolsSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

/** Creates one record of each kind in Green Valley and returns its id by route parameter. */
function foreignIds($test): array
{
    $school = $test->greenValley();

    return $test->inSchool($school, fn () => [
        'branch' => SchoolBranch::query()->firstOrFail()->id,
        'academicSession' => AcademicSession::query()->firstOrFail()->id,
        'schoolClass' => SchoolClass::query()->firstOrFail()->id,
        'section' => Section::query()->firstOrFail()->id,
        'subject' => Subject::query()->firstOrFail()->id,
        'stream' => Stream::query()->create(['name' => 'Green stream'])->id,
        'holiday' => Holiday::query()->firstOrFail()->id,
        'teacherAssignment' => TeacherAssignment::query()->create([
            'section_id' => Section::query()->firstOrFail()->id, 'subject_id' => Subject::query()->firstOrFail()->id,
            'user_id' => $test->user('teacher@greenvalley.test')->id, 'from_date' => '2026-04-01',
        ])->id,
        'student' => Student::query()->firstOrFail()->id,
        'studentDocument' => StudentDocument::query()->create(['student_id' => Student::query()->firstOrFail()->id, 'title' => 'Green secret', 'file_path' => 'x', 'mime' => 'application/pdf', 'size_bytes' => 1])->id,
        'studentImport' => StudentImport::query()->create(['academic_session_id' => AcademicSession::query()->firstOrFail()->id, 'total_rows' => 1, 'valid_rows' => 1, 'created_by' => 1])->id,
        'enquiry' => AdmissionEnquiry::query()->create(['academic_session_id' => AcademicSession::query()->firstOrFail()->id, 'class_level' => 6, 'source' => 'phone', 'child_name' => 'Green child', 'guardian_name' => 'Green parent', 'mobile' => '9000022222'])->id,
        'application' => AdmissionApplication::query()->create([
            'academic_session_id' => AcademicSession::query()->firstOrFail()->id, 'application_no' => 'G1', 'class_level' => 6, 'first_name' => 'Green', 'dob' => '2015-01-01', 'gender' => 'male',
            'guardian_name' => 'Green parent', 'guardian_relation' => 'father', 'mobile' => '9000022222',
        ])->id,
        'documentRequirement' => DocumentRequirement::query()->create(['name' => 'Green paper', 'from_level' => 1, 'to_level' => 12, 'is_mandatory' => true])->id,
        'correction' => AttendanceCorrection::query()->create(['enrollment_id' => StudentEnrollment::query()->firstOrFail()->id, 'date' => '2026-04-02', 'to_status' => 'present', 'reason' => 'Green secret', 'requested_by' => 1])->id,
        'member' => $test->membership('teacher@greenvalley.test', $school)->id,
        'invitation' => UserInvitation::query()->create(['name' => 'Asha Rao', 'email' => 'asha@greenvalley.test', 'role_ids' => [1]])->id,
        'role' => Role::query()->create(['name' => 'custom_x', 'guard_name' => 'web', 'school_id' => $school->id, 'display_name' => 'Coach', 'is_system' => false])->id,
    ]);
}

it('answers 404 for another school\'s record on every tenant route that takes an id', function () {
    $ids = foreignIds($this);
    $payload = [
        'branch' => ['name' => 'Taken over'],
        'role' => ['display_name' => 'Taken over'],
        'member' => ['status' => 'suspended'],
        'academicSession' => ['name' => 'Taken over'],
        'schoolClass' => ['name' => 'X'],
        'section' => ['name' => 'X'],
        'subject' => ['name' => 'X'],
        'stream' => ['name' => 'X'],
        'holiday' => ['name' => 'X', 'starts_on' => '2026-05-01', 'ends_on' => '2026-05-01', 'type' => 'school'],
        'documentRequirement' => ['name' => 'X'],
        'correction' => ['approve' => true],
        'enquiry' => ['notes' => 'X'],
    ];
    $child = ['academic_session_id' => $this->inSchool($this->sunrise(), fn () => AcademicSession::query()->firstOrFail()->id), 'class_level' => 6, 'first_name' => 'X', 'dob' => '2015-01-01', 'gender' => 'male', 'guardian_name' => 'X', 'guardian_relation' => 'father', 'mobile' => '9000000001'];
    $checked = 0;
    [$section, $guardian] = $this->inSchool($this->sunrise(), fn () => [Section::query()->firstOrFail()->id, Guardian::query()->firstOrFail()->id]);

    foreach (Route::getRoutes() as $route) {
        if (! in_array('tenant.resolve', $route->gatherMiddleware(), true) || $route->parameterNames() === []) {
            continue;
        }

        $name = $route->parameterNames()[0];
        expect($ids)->toHaveKey($name); // a new kind of record must be added above
        // A valid body, so that only the foreign id can be the reason for refusing.
        $body = match (true) {
            str_ends_with($route->uri(), '/roles') => ['role_ids' => [$this->role($this->sunrise(), 'librarian')->id]],
            str_ends_with($route->uri(), '/subjects') => ['subjects' => []],
            str_ends_with($route->uri(), '/class-teacher') => ['user_id' => null],
            str_ends_with($route->uri(), '/teachers') => ['user_id' => $this->user('teacher@sunrise.test')->id, 'subject_id' => 1],
            str_ends_with($route->uri(), '/roll-numbers') => [],
            str_ends_with($route->uri(), '/place') => ['section_id' => $section, 'roll_no' => null],
            str_ends_with($route->uri(), '/leave') => ['status' => 'withdrawn', 'left_on' => '2026-05-01', 'reason' => 'x'],
            str_ends_with($route->uri(), '/enrol') => ['section_id' => $section],
            str_ends_with($route->uri(), '/application') => $child,
            str_ends_with($route->uri(), '/reject') => ['remarks' => 'x'],
            str_ends_with($route->uri(), '/return') => ['section_id' => $section],
            str_ends_with($route->uri(), '/guardians') => ['name' => 'X', 'mobile' => '9000000001', 'relation' => 'father'],
            str_contains($route->uri(), '/guardians/') => $route->methods()[0] === 'PUT' ? ['relation' => 'father'] : [],
            str_ends_with($route->uri(), '/consents') => ['guardian_id' => $guardian, 'purposes' => []],
            str_ends_with($route->uri(), '/photo') && $route->methods()[0] === 'POST' => ['photo' => UploadedFile::fake()->image('p.jpg', 200, 200)],
            str_ends_with($route->uri(), '/documents') && $route->methods()[0] === 'POST' => ['title' => 'X', 'file' => UploadedFile::fake()->image('p.jpg', 200, 200)],
            str_ends_with($route->uri(), '{studentDocument}') && $route->methods()[0] === 'PATCH' => ['verified' => true],
            default => $payload[$name] ?? [],
        };
        $uri = str_replace(['api/v1/', '{'.$name.'}', '{guardian}', '{studentDocument}'], ['', (string) $ids[$name], (string) $guardian, (string) $ids['studentDocument']], $route->uri());

        expect($this->api($route->methods()[0], $uri, $body, as: 'admin@sunrise.test')->status())->toBe(404, $route->methods()[0].' '.$uri); // holds every permission these routes need
        $checked++;
    }

    expect($checked)->toBeGreaterThanOrEqual(65);
    $this->inSchool($this->greenValley(), function () use ($ids) {
        expect(SchoolBranch::query()->find($ids['branch'])->name)->toBe('Main Campus')
            ->and(Role::query()->find($ids['role'])->display_name)->toBe('Coach')
            ->and(SchoolMembership::query()->find($ids['member'])->status)->toBe('active')
            ->and(UserInvitation::query()->find($ids['invitation'])->revoked_at)->toBeNull();
    });
});

it('lists only the active school\'s records', function () {
    foreignIds($this);
    $this->inSchool($this->greenValley(), fn () => SupportTicket::query()->create([
        'raised_by_user_id' => $this->user('owner@greenvalley.test')->id, 'subject' => 'Green secret', 'body' => 'x',
    ]));
    $this->api('PUT', 'school/profile', ['city' => 'Jaunpur'], as: 'owner@greenvalley.test')->assertOk();

    foreach (['members', 'invitations', 'branches', 'roles', 'support-tickets', 'audit-logs', 'school/profile', 'dashboard', 'subscription', 'streams', 'holidays', 'subjects', 'classes', 'teachers', 'academic-sessions', 'students', 'enquiries', 'applications', 'document-requirements', 'attendance/overview', 'attendance/corrections', 'reports/register'] as $uri) {
        $body = $this->api('GET', $uri.($uri === 'attendance/overview' ? '' : '?per_page=100'), as: 'owner@sunrise.test')->assertOk()->getContent();
        expect($body)->not->toContain('greenvalley')->not->toContain('Green')->not->toContain('Coach');
    }

    expect($this->api('GET', 'guardians?per_page=100', as: 'admin@sunrise.test')->assertOk()->json('data'))->toHaveCount($this->inSchool($this->sunrise(), fn () => Guardian::query()->count()));

    // Addresses that name a record in the query refuse one of another school too.
    $ids = $this->inSchool($this->greenValley(), fn () => ['section' => Section::query()->firstOrFail()->id, 'class' => SchoolClass::query()->firstOrFail()->id, 'year' => AcademicSession::query()->firstOrFail()->id, 'place' => StudentEnrollment::query()->firstOrFail()->id]);

    foreach ([
        ['GET', "attendance?section_id={$ids['section']}&date=2026-06-01", []], ['GET', "attendance/month?section_id={$ids['section']}&month=2026-06", []],
        ['GET', "attendance/month/export?section_id={$ids['section']}&month=2026-06", []], ['GET', "reports/strength?session_id={$ids['year']}", []],
        ['GET', "reports/strength/export?session_id={$ids['year']}", []], ['GET', "promotions?class_id={$ids['class']}&to_session_id={$ids['year']}", []],
        ['PUT', 'attendance', ['section_id' => $ids['section'], 'date' => '2026-06-01', 'marks' => [['enrollment_id' => $ids['place'], 'status' => 'absent']]]],
        ['POST', 'attendance/corrections', ['enrollment_id' => $ids['place'], 'date' => '2026-06-01', 'status' => 'absent', 'reason' => 'x']],
        ['POST', 'promotions', ['class_id' => $ids['class'], 'to_session_id' => $ids['year'], 'rows' => [['enrollment_id' => $ids['place'], 'action' => 'skip']]]],
    ] as [$method, $uri, $body]) {
        expect($this->api($method, $uri, $body, as: 'admin@sunrise.test')->status())->toBe(422, "$method $uri");
    }

    $roles = collect($this->api('GET', 'roles', as: 'owner@sunrise.test')->json('data'))->pluck('id');
    expect(Role::query()->whereIn('id', $roles)->pluck('school_id')->unique()->all())->toBe([$this->sunrise()->id]);
});

it('refuses a client-supplied school_id that is not the active school', function (string $method, string $uri) {
    $this->api($method, $uri, ['school_id' => $this->greenValley()->id], as: 'owner@sunrise.test')
        ->assertForbidden()->assertJsonPath('code', 'tenant-mismatch');
})->with([['GET', 'school/profile'], ['PUT', 'school/profile'], ['POST', 'invitations'], ['GET', 'members']]);

it('refuses switching to a school the user does not belong to, without saying whether it exists', function () {
    $token = $this->tokenFor('owner@sunrise.test');
    $real = $this->api('POST', 'auth/switch-tenant', ['school_id' => $this->greenValley()->id], token: $token)->assertForbidden();
    $fake = $this->api('POST', 'auth/switch-tenant', ['school_id' => 999999], token: $token)->assertForbidden();

    expect($real->json('code'))->toBe('not-a-member')->and($fake->json('detail'))->toBe($real->json('detail'));
    $this->api('GET', 'school/profile', token: $token)->assertJsonPath('data.code', 'SUN');
});

it('gives a person in two schools only the permissions of the active one', function () {
    $token = $this->tokenFor(DemoSchoolsSeeder::SHARED_USER, $this->sunrise());
    $this->api('GET', 'members', token: $token)->assertOk(); // principal in Sunrise

    $this->api('POST', 'auth/switch-tenant', ['school_id' => $this->greenValley()->id], token: $token)->assertOk()
        ->assertJsonPath('data.active_school.roles.0.slug', 'subject_teacher');
    $this->api('GET', 'members', token: $token)->assertForbidden(); // teacher in Green Valley
});

it('cuts access as soon as a membership is suspended, and does not fall back to another school', function () {
    $token = $this->tokenFor(DemoSchoolsSeeder::SHARED_USER, $this->sunrise());
    SchoolMembership::acrossSchools()->whereKey($this->membership(DemoSchoolsSeeder::SHARED_USER, $this->sunrise())->id)->update(['status' => 'suspended']);

    $this->api('GET', 'dashboard', token: $token)->assertForbidden()->assertJsonPath('code', 'no-active-school');
    $this->api('GET', 'auth/me', token: $token)->assertOk()->assertJsonPath('data.active_school', null);
});

it('reads nothing when no school is active', function () {
    app(TenantContext::class)->clear();
    expect(SchoolBranch::query()->count())->toBe(0)->and(AuditLog::query()->count())->toBe(0)
        ->and(SchoolBranch::acrossSchools()->count())->toBe(2);
});

it('refuses to create or move a record across schools', function () {
    app(TenantContext::class)->clear();
    expect(fn () => SchoolBranch::query()->create(['name' => 'X', 'code' => 'X']))->toThrow(RuntimeException::class);

    $this->inSchool($this->sunrise(), function () {
        $other = $this->greenValley()->id;
        expect(fn () => SchoolBranch::query()->create(['school_id' => $other, 'name' => 'X', 'code' => 'X']))->toThrow(RuntimeException::class)
            ->and(fn () => SchoolBranch::query()->firstOrFail()->update(['school_id' => $other]))->toThrow(RuntimeException::class);
    });
});

it('allows the same branch code in two schools but not twice in one', function () {
    expect(SchoolBranch::acrossSchools()->where('code', 'MAIN')->count())->toBe(2);
    $this->inSchool($this->sunrise(), fn () => expect(fn () => SchoolBranch::query()->create(['name' => 'Copy', 'code' => 'MAIN']))
        ->toThrow(UniqueConstraintViolationException::class));
});

it('fails a job whose school id was tampered with, and sends nothing', function () {
    Notification::fake();
    $invitation = foreignIds($this)['invitation'];

    expect(fn () => SendInvitation::dispatchSync($this->sunrise()->id, $invitation))->toThrow(ModelNotFoundException::class);
    Notification::assertNothingSent();
    expect(app(TenantContext::class)->has())->toBeFalse();
});

it('keeps cached settings separate per school', function () {
    $this->api('PUT', 'school/settings', ['settings' => ['school_day.start' => '07:15']], as: 'owner@sunrise.test')->assertOk();
    $this->api('GET', 'school/settings', as: 'owner@greenvalley.test')->assertOk()->assertJsonFragment(['school_day.start' => '08:00']);
    $this->api('GET', 'school/settings', as: 'owner@sunrise.test')->assertOk()->assertJsonFragment(['school_day.start' => '07:15']);

    $this->inSchool($this->greenValley(), fn () => expect(app(SchoolSettings::class)->all()['school_day.start'])->toBe('08:00')
        ->and(SchoolSetting::query()->count())->toBe(0));
});

it('stores files under the school\'s own prefix and serves only its own logo', function () {
    Storage::fake('local');
    $png = UploadedFile::fake()->image('logo.png', 100, 100);
    $this->api('POST', 'school/logo', ['logo' => $png], as: 'owner@sunrise.test')->assertOk()->assertJsonPath('data.has_logo', true);

    expect($this->sunrise()->logo_path)->toStartWith('schools/'.$this->sunrise()->id.'/');
    $this->api('GET', 'school/logo', as: 'parent@sunrise.test')->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->api('GET', 'school/logo', as: 'owner@greenvalley.test')->assertNotFound();
});

it('restores the previous school after nested work, even when it fails', function () {
    $context = app(TenantContext::class);
    $context->set($this->sunrise()->id);

    try {
        $context->runFor($this->greenValley()->id, fn () => throw new LogicException('boom'));
    } catch (LogicException) {
    }

    expect($context->id())->toBe($this->sunrise()->id);
});
