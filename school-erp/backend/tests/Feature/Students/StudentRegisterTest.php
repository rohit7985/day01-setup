<?php

declare(strict_types=1);

use App\Domain\Academics\Actions\AssignTeacher;
use App\Domain\Academics\Models\AcademicSession;
use App\Domain\Academics\Models\Section;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Students\Models\Guardian;
use App\Domain\Students\Models\Student;
use App\Domain\Students\Models\StudentEnrollment;
use App\Domain\Students\Models\StudentImport;
use App\Domain\Tenancy\Models\Subscription;
use App\Support\Sheets;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

const OFFICE = 'admin@sunrise.test';

function sections($test): array
{
    return $test->inSchool($test->sunrise(), fn () => Section::query()->with('schoolClass')->orderBy('id')->get()->mapWithKeys(fn ($s) => [$s->schoolClass->name.$s->name => $s->id])->all());
}

function newChild($test, array $changes = []): array
{
    return $changes + [
        'first_name' => 'Tara', 'last_name' => 'Mishra', 'dob' => '2015-02-03', 'gender' => 'female', 'section_id' => sections($test)['Class 6A'],
        'guardians' => [['name' => 'Rekha Mishra', 'mobile' => '9000011111', 'relation' => 'mother']],
    ];
}

it('admits a child with a number, a place, a main guardian and only the consent that was given', function () {
    $data = $this->api('POST', 'students', newChild($this, ['consents' => ['school_record']]), as: OFFICE)->assertCreated()->json('data');
    $year = $this->inSchool($this->sunrise(), fn () => AcademicSession::query()->where('status', 'current')->firstOrFail()->start_date->year);

    expect($data['admission_number'])->toMatch("/^$year-\\d{4}$/")->and($data['class'])->toBe('Class 6')->and($data['status'])->toBe('active')
        ->and($data['guardians'][0])->toMatchArray(['is_primary' => true, 'is_emergency_contact' => true, 'relation' => 'mother'])
        ->and(array_column($data['consents'], 'purpose'))->toBe(['school_record']);

    // The log says who and when, without copying the child's details.
    $log = $this->inSchool($this->sunrise(), fn () => AuditLog::query()->where('action', 'student.admitted')->latest('id')->firstOrFail());
    expect(json_encode($log->after_json))->not->toContain('Tara')->not->toContain('9000011111');
});

it('asks before adding the same child twice, and links brothers and sisters to one parent', function () {
    $first = $this->api('POST', 'students', newChild($this), as: OFFICE)->assertCreated()->json('data');
    $this->api('POST', 'students', newChild($this), as: OFFICE)->assertConflict()->assertJsonPath('code', 'possible-duplicate')
        ->assertJsonPath('detail', fn ($text) => str_contains($text, $first['admission_number']));
    $this->api('POST', 'students', newChild($this, ['allow_duplicate' => true]), as: OFFICE)->assertCreated();

    $brother = $this->api('POST', 'students', newChild($this, ['first_name' => 'Rohan', 'gender' => 'male']), as: OFFICE)->assertCreated()->json('data');
    expect(array_column($brother['siblings'], 'id'))->toContain($first['id'])
        ->and($this->inSchool($this->sunrise(), fn () => Guardian::query()->where('mobile', '9000011111')->count()))->toBe(1);
});

it('gives numbers in order and skips one typed by hand', function () {
    $number = fn () => $this->api('POST', 'students', newChild($this, ['allow_duplicate' => true]), as: OFFICE)->assertCreated()->json('data.admission_number');
    $first = $number();
    $next = substr($first, 0, 5).sprintf('%04d', (int) substr($first, 5) + 1);
    $this->api('POST', 'students', newChild($this, ['allow_duplicate' => true, 'admission_number' => $next]), as: OFFICE)->assertCreated();
    expect($number())->toBe(substr($first, 0, 5).sprintf('%04d', (int) substr($first, 5) + 2));
});

it('refuses a full section, a taken roll number, another school\'s section and Aadhaar', function () {
    $sections = sections($this);
    $this->inSchool($this->sunrise(), fn () => Section::query()->whereKey($sections['Class 7A'])->update(['capacity' => 5])); // five demo students
    $foreign = $this->inSchool($this->greenValley(), fn () => Section::query()->firstOrFail()->id);

    foreach ([
        [['section_id' => $sections['Class 7A']], 'section_id'], [['roll_no' => 1], 'roll_no'], [['section_id' => $foreign], 'section_id'],
        [['aadhaar_number' => '123412341234'], 'aadhaar_number'], [['dob' => '2090-01-01'], 'dob'], [['guardians' => []], 'guardians'],
    ] as [$change, $field]) {
        $this->api('POST', 'students', newChild($this, $change), as: OFFICE)->assertUnprocessable()->assertJsonValidationErrors($field);
    }
});

it('stops at the number of students in the plan', function () {
    $this->inSchool($this->sunrise(), fn () => Subscription::query()->firstOrFail()->plan->update(['limits' => ['students' => 30, 'staff' => 50, 'branches' => 5]]));
    $this->api('POST', 'students', newChild($this), as: OFFICE)->assertForbidden()->assertJsonPath('code', 'plan-limit-exceeded');
});

it('shows a teacher only the students of their own sections', function () {
    $sections = sections($this);
    $teacher = 'teacher@sunrise.test'; // class teacher of 6A
    $list = $this->api('GET', 'students?per_page=100', as: $teacher)->assertOk()->json('data');
    expect($list)->toHaveCount(5)->and(array_unique(array_column($list, 'section_id')))->toBe([$sections['Class 6A']]);

    $other = $this->inSchool($this->sunrise(), fn () => StudentEnrollment::query()->where('section_id', $sections['Class 7B'])->firstOrFail()->student_id);
    $this->api('GET', "students/$other", as: $teacher)->assertNotFound();
    $this->api('GET', "students/$other/photo", as: $teacher)->assertNotFound();
    $this->api('GET', "students/{$list[0]['id']}", as: $teacher)->assertOk()->assertJsonStructure(['data' => ['dob', 'guardians']]);
    $this->api('PATCH', "students/{$list[0]['id']}", ['first_name' => 'X'], as: $teacher)->assertForbidden();

    // The access ends with the assignment.
    $this->inSchool($this->sunrise(), fn () => app(AssignTeacher::class)->classTeacher(Section::query()->findOrFail($sections['Class 6A']), null, 1));
    $this->api('GET', 'students', as: $teacher)->assertOk()->assertJsonPath('data', []);
});

it('shows a librarian enough to find a child, and nothing private', function () {
    $user = $this->user('teacher@sunrise.test');
    $this->api('PUT', 'members/'.$this->membership($user->email, $this->sunrise())->id.'/roles', ['role_ids' => [$this->role($this->sunrise(), 'librarian')->id]], as: 'owner@sunrise.test')->assertOk();
    $id = $this->api('GET', 'students', as: $user->email)->assertOk()->json('data.0.id');
    $data = $this->api('GET', "students/$id", as: $user->email)->assertOk()->json('data');
    expect($data)->toHaveKeys(['name', 'class', 'guardian'])->not->toHaveKeys(['dob', 'address_line1', 'consents', 'siblings']);
    $this->api('GET', "students/$id/documents", as: $user->email)->assertForbidden();
    $this->api('GET', 'students/export', as: $user->email)->assertForbidden();
});

it('finds students by words of the name, number or a parent\'s phone', function () {
    $made = $this->api('POST', 'students', newChild($this), as: OFFICE)->assertCreated()->json('data');

    foreach (['tara mish', 'Mishra Tara', $made['admission_number'], '9000011111'] as $words) {
        expect(array_column($this->api('GET', 'students?q='.urlencode($words), as: OFFICE)->assertOk()->json('data'), 'id'))->toBe([$made['id']]);
    }

    $this->api('GET', 'students?q='.urlencode('tara 100%'), as: OFFICE)->assertOk()->assertJsonPath('data', []);
    $this->api('GET', 'students?filter[section]='.sections($this)['Class 6B'], as: OFFICE)->assertOk()->assertJsonCount(5, 'data');
});

it('moves a student, numbers a section by name, and never holds a number twice', function () {
    $sections = sections($this);
    $made = $this->api('POST', 'students', newChild($this), as: OFFICE)->json('data');
    $this->api('PUT', "students/{$made['id']}/place", ['section_id' => $sections['Class 6B'], 'roll_no' => 3], as: OFFICE)->assertUnprocessable()->assertJsonValidationErrors('roll_no');
    $this->api('PUT', "students/{$made['id']}/place", ['section_id' => $sections['Class 6B'], 'roll_no' => null], as: OFFICE)->assertOk()->assertJsonPath('data.section', 'B');
    $this->api('POST', "sections/{$sections['Class 6B']}/roll-numbers", as: OFFICE)->assertOk()->assertJsonPath('data.numbered', 6);
    $rows = collect($this->api('GET', 'students?filter[section]='.$sections['Class 6B'], as: OFFICE)->json('data'))->sortBy('roll_no');
    expect($rows->pluck('roll_no')->values()->all())->toBe([1, 2, 3, 4, 5, 6])->and($rows->pluck('name')->values()->all())->toBe($rows->pluck('name')->sort()->values()->all());
});

it('records leaving and coming back without deleting anything', function () {
    $made = $this->api('POST', 'students', newChild($this, ['admitted_on' => '2026-04-01']), as: OFFICE)->assertCreated()->json('data');
    $leave = ['status' => 'withdrawn', 'left_on' => '2026-06-30', 'reason' => 'Family moved'];
    $this->api('POST', "students/{$made['id']}/leave", ['left_on' => '2026-03-01'] + $leave, as: OFFICE)->assertUnprocessable();
    $this->api('POST', "students/{$made['id']}/leave", $leave, as: OFFICE)->assertOk()->assertJsonPath('data.status', 'withdrawn')->assertJsonPath('data.enrollments.0.ends_on', '2026-06-30');
    $this->api('POST', "students/{$made['id']}/leave", $leave, as: OFFICE)->assertConflict();
    $this->api('GET', 'students?q=tara', as: OFFICE)->assertJsonPath('data', []);
    $this->api('GET', 'students?q=tara&filter[status]=withdrawn', as: OFFICE)->assertJsonCount(1, 'data');
    $this->api('POST', "students/{$made['id']}/return", ['section_id' => sections($this)['Class 6B']], as: OFFICE)->assertOk()
        ->assertJsonPath('data.status', 'active')->assertJsonPath('data.section', 'B')->assertJsonCount(1, 'data.enrollments');
})->skip(fn () => now()->lt('2026-07-01'), 'uses fixed dates');

it('keeps a photo only while the guardian agrees, and serves it privately', function () {
    Storage::fake('local');
    $made = $this->api('POST', 'students', newChild($this), as: OFFICE)->json('data');
    $photo = fn () => ['photo' => UploadedFile::fake()->image('child.jpg', 800, 900)];
    $this->api('POST', "students/{$made['id']}/photo", $photo(), as: OFFICE)->assertConflict()->assertJsonPath('code', 'photo-consent-missing');

    $guardian = $made['guardians'][0]['id'];
    $this->api('PUT', "students/{$made['id']}/consents", ['guardian_id' => $guardian, 'purposes' => ['school_record', 'photo']], as: OFFICE)->assertOk();
    $this->api('POST', "students/{$made['id']}/photo", $photo(), as: OFFICE)->assertOk()->assertJsonPath('data.has_photo', true);
    $path = $this->inSchool($this->sunrise(), fn () => Student::query()->findOrFail($made['id'])->photo_path);
    expect($path)->toStartWith('schools/'.$this->sunrise()->id.'/students/');
    $this->api('GET', "students/{$made['id']}/photo", as: OFFICE)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    $this->api('GET', "students/{$made['id']}/photo", as: 'admin@greenvalley.test')->assertNotFound();
    $this->api('GET', "students/{$made['id']}/photo", as: 'parent@sunrise.test')->assertForbidden();

    $after = $this->api('PUT', "students/{$made['id']}/consents", ['guardian_id' => $guardian, 'purposes' => ['school_record']], as: OFFICE)->assertOk()->json('data');
    expect($after['has_photo'])->toBeFalse()->and(collect($after['consents'])->firstWhere('purpose', 'photo')['withdrawn_at'])->not->toBeNull();
    Storage::disk('local')->assertMissing($path);
});

it('stores documents by content, sends them as downloads, and refuses a disguised file', function () {
    Storage::fake('local');
    $id = $this->inSchool($this->sunrise(), fn () => Student::query()->firstOrFail()->id);
    // Real files: Laravel's fakes report a type taken from the name, which is exactly what must not be trusted.
    $file = function (string $content): UploadedFile {
        file_put_contents($path = tempnam(sys_get_temp_dir(), 'test'), $content);

        return new UploadedFile($path, 'birth.pdf', 'application/pdf', test: true);
    };
    $disguised = $file('<html><script>alert(1)</script></html>');
    $this->api('POST', "students/$id/documents", ['title' => 'Birth certificate', 'file' => $disguised], as: OFFICE)->assertUnprocessable();

    $pdf = $file("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
    $document = $this->api('POST', "students/$id/documents", ['title' => 'Birth certificate', 'file' => $pdf], as: OFFICE)->assertCreated()->json('data');
    $this->api('GET', "student-documents/{$document['id']}", as: OFFICE)->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=birth-certificate.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->api('PATCH', "student-documents/{$document['id']}", ['verified' => true], as: OFFICE)->assertOk()->assertJsonPath('data.verified_at', fn ($at) => $at !== null);
    $this->api('DELETE', "student-documents/{$document['id']}", as: OFFICE)->assertNoContent();
    expect(Storage::disk('local')->allFiles())->toBe([]);
});

it('keeps one main guardian at all times', function () {
    $made = $this->api('POST', 'students', newChild($this), as: OFFICE)->json('data');
    $mother = $made['guardians'][0]['id'];
    $this->api('DELETE', "students/{$made['id']}/guardians/$mother", as: OFFICE)->assertConflict();
    $this->api('PATCH', "students/{$made['id']}/guardians/$mother", ['is_primary' => false], as: OFFICE)->assertUnprocessable();
    $data = $this->api('POST', "students/{$made['id']}/guardians", ['name' => 'Anil Mishra', 'mobile' => '9000022222', 'relation' => 'father', 'is_primary' => true], as: OFFICE)->assertCreated()->json('data');
    expect(array_column($data['guardians'], 'is_primary', 'name'))->toBe(['Anil Mishra' => true, 'Rekha Mishra' => false]);
    $this->api('DELETE', "students/{$made['id']}/guardians/$mother", as: OFFICE)->assertOk()->assertJsonCount(1, 'data.guardians');
});

it('refuses to change or delete an enrolment of a closed year', function () {
    $this->inSchool($this->sunrise(), function () {
        $row = StudentEnrollment::query()->firstOrFail();
        expect(fn () => $row->delete())->toThrow(LogicException::class);
        AcademicSession::query()->whereKey($row->academic_session_id)->update(['status' => 'closed']);
        expect(fn () => $row->refresh()->update(['roll_no' => 99]))->toThrow(LogicException::class);
    });
});

// ---- Excel ----

$sheet = function (array $rows, array $headings = ['First name', 'Last name', 'Date of birth', 'Gender', 'Class', 'Section', 'Roll number', 'Guardian name', 'Relation', 'Guardian mobile']): UploadedFile {
    $path = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
    Sheets::write($path, $headings, $rows);

    return new UploadedFile($path, 'students.xlsx', test: true);
};
$upload = fn ($test, UploadedFile $file) => $test->api('POST', 'students/import', [
    'file' => $file, 'academic_session_id' => $test->inSchool($test->sunrise(), fn () => AcademicSession::query()->firstOrFail()->id),
], as: OFFICE);

it('previews an upload row by row, adds only the good rows once confirmed, and deletes the file', function () use ($sheet, $upload) {
    Storage::fake('local');
    $before = $this->inSchool($this->sunrise(), fn () => Student::query()->count());
    $preview = $upload($this, $sheet([
        ['Meena', 'Rai', '12/08/2015', 'F', '6', 'a', null, 'Suresh Rai', 'Father', 9000033333],
        ['Vikas', 'Rai', '2014-01-05', 'Boy', 'Class 7', 'B', 40, 'Suresh Rai', 'father', '90000 33333'],
        ['Bad', 'Date', '31/02/2015', 'F', '6', 'A', null, 'X', 'father', '9000033334'],
        ['No', 'Section', '2015-02-01', 'F', '9', 'Z', null, 'X', 'father', '12'],
        ['Meena', 'Rai', '2015-08-12', 'female', '6', 'B', null, 'Suresh Rai', 'father', '9000033333'],
    ]))->assertCreated()->json('data');

    expect($preview)->toMatchArray(['total_rows' => 5, 'valid_rows' => 2, 'status' => 'previewed'])
        ->and(array_column($preview['problems'], 'line'))->toBe([4, 5, 6])
        ->and($preview['problems'][1]['errors'])->toHaveCount(2)
        ->and($this->inSchool($this->sunrise(), fn () => Student::query()->count()))->toBe($before);

    $this->api('POST', "students/import/{$preview['id']}/confirm", as: OFFICE)->assertOk();
    $this->api('GET', "students/import/{$preview['id']}", as: OFFICE)->assertOk()->assertJsonPath('data.status', 'done')->assertJsonPath('data.created_rows', 2);
    $this->api('POST', "students/import/{$preview['id']}/confirm", as: OFFICE)->assertConflict();
    expect(Storage::disk('local')->allFiles())->toBe([])
        ->and($this->inSchool($this->sunrise(), fn () => Guardian::query()->where('mobile', '9000033333')->count()))->toBe(1);
});

it('reads back its own export: every row is recognised as already on the register', function () use ($upload) {
    Storage::fake('local');
    $response = $this->api('GET', 'students/export', as: OFFICE)->assertOk();
    $copy = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
    copy($response->baseResponse->getFile()->getPathname(), $copy);
    $preview = $upload($this, new UploadedFile($copy, 'students.xlsx', test: true))->assertCreated()->json('data');
    expect($preview)->toMatchArray(['total_rows' => 30, 'valid_rows' => 0])->and($preview['problems'][0]['errors'])->toHaveCount(3); // number, roll number, child

    // In a school year without these children the same file is accepted as it is.
    $this->inSchool($this->sunrise(), function () {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (['student_enrollments', 'student_guardians', 'consent_records', 'students'] as $table) {
            DB::table($table)->where('school_id', $this->sunrise()->id)->delete();
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    });
    $again = $upload($this, new UploadedFile($copy, 'students.xlsx', test: true))->assertCreated()->json('data');
    expect($again)->toMatchArray(['total_rows' => 30, 'valid_rows' => 30, 'problems' => []]);
    $this->api('POST', "students/import/{$again['id']}/confirm", as: OFFICE)->assertOk()->assertJsonPath('data.status', fn ($s) => in_array($s, ['running', 'done'], true));
    expect($this->inSchool($this->sunrise(), fn () => Student::query()->count()))->toBe(30);
});

it('refuses a file without the needed columns, an empty one, and one that is not a spreadsheet', function () use ($sheet, $upload) {
    $upload($this, $sheet([['A']], ['First name']))->assertUnprocessable()->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, 'Guardian mobile'));
    $upload($this, $sheet([]))->assertUnprocessable();
    $upload($this, UploadedFile::fake()->createWithContent('list.xlsx', 'not a zip'))->assertUnprocessable();
});

it('writes text that looks like a formula as text', function () {
    $this->api('POST', 'students', newChild($this, ['first_name' => '=1+1']), as: OFFICE)->assertCreated();
    $file = $this->api('GET', 'students/export', as: OFFICE)->assertOk()->baseResponse->getFile()->getPathname();
    $xml = (string) file_get_contents('zip://'.$file.'#xl/worksheets/sheet1.xml');
    expect($xml)->toContain('=1+1')->not->toContain('<f>');
});

it('throws away an upload nobody confirmed', function () use ($sheet, $upload) {
    Storage::fake('local');
    $id = $upload($this, $sheet([['Meena', 'Rai', '12/08/2015', 'F', '6', 'A', null, 'Suresh Rai', 'Father', '9000033333']]))->json('data.id');
    $this->travel(25)->hours();
    $this->artisan('students:discard-imports')->assertSuccessful();
    expect(Storage::disk('local')->allFiles())->toBe([])->and($this->inSchool($this->sunrise(), fn () => StudentImport::query()->findOrFail($id)->status))->toBe('expired');
});
