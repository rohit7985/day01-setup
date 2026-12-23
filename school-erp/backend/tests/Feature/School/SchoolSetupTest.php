<?php

declare(strict_types=1);

use App\Domain\Platform\Models\AuditLog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

it('updates the profile and audits only what changed', function () {
    $this->api('PUT', 'school/profile', ['city' => 'Jaunpur', 'state' => 'Uttar Pradesh'], as: 'owner@sunrise.test')->assertOk()->assertJsonPath('data.city', 'Jaunpur');
    $log = AuditLog::acrossSchools()->where('action', 'school.profile_updated')->firstOrFail();
    expect($log->before_json)->toMatchArray(['city' => 'Mariahu'])->not->toHaveKey('state');
});

it('refuses fields a client must not set', function (string $field, mixed $value) {
    $this->api('PUT', 'school/profile', [$field => $value], as: 'owner@sunrise.test')->assertStatus(422)->assertJsonStructure(['errors' => [$field]]);
})->with([['status', 'archived'], ['code', 'HACK'], ['logo_path', 'schools/2/x.png'], ['created_by', 1], ['role', 'school_owner']]);

it('validates profile formats', function (string $field, string $value) {
    $this->api('PUT', 'school/profile', [$field => $value], as: 'owner@sunrise.test')->assertStatus(422)->assertJsonStructure(['errors' => [$field]]);
})->with([['pin_code', '012345'], ['udise_code', '123'], ['contact_phone', '12345'], ['website', 'javascript:alert(1)'], ['board', 'other']]);

it('validates settings and refuses unknown ones', function (array $settings) {
    $this->api('PUT', 'school/settings', ['settings' => $settings], as: 'owner@sunrise.test')->assertStatus(422);
})->with([
    'unknown' => [['made.up' => 1]], 'bad month' => [['academic_year.start_month' => 13]], 'bad day' => [['working_days' => ['mon', 'funday']]],
    'no days' => [['working_days' => []]], 'ends before start' => [['school_day.start' => '14:00', 'school_day.end' => '08:00']],
]);

it('refuses uploads that are not really images', function () {
    Storage::fake('local');
    $php = UploadedFile::fake()->createWithContent('logo.png', '<?php echo 1;');
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');

    foreach ([$php, $svg] as $file) {
        $this->api('POST', 'school/logo', ['logo' => $file], as: 'owner@sunrise.test')->assertStatus(422);
    }

    Storage::disk('local')->assertDirectoryEmpty('/');
});

it('re-encodes the logo, dropping anything appended to it, and removes the old file', function () {
    Storage::fake('local');
    $image = UploadedFile::fake()->image('a.png', 600, 300)->getContent();
    $this->api('POST', 'school/logo', ['logo' => UploadedFile::fake()->createWithContent('a.png', $image.'<?php evil();')], as: 'owner@sunrise.test')->assertOk();
    $first = $this->sunrise()->logo_path;
    expect(Storage::get($first))->not->toContain('evil')->and(getimagesizefromstring(Storage::get($first))[0])->toBe(512);

    $this->api('POST', 'school/logo', ['logo' => UploadedFile::fake()->image('b.png', 64, 64)], as: 'owner@sunrise.test')->assertOk();
    Storage::disk('local')->assertMissing($first);
});

it('protects the main branch and keeps codes unique per school', function () {
    $main = $this->api('GET', 'branches', as: 'owner@sunrise.test')->json('data.0.id');
    $this->api('PATCH', "branches/$main", ['status' => 'inactive'], as: 'owner@sunrise.test')->assertStatus(409);
    $this->api('PATCH', "branches/$main", ['code' => 'MAIN', 'name' => 'Head Campus'], as: 'owner@sunrise.test')->assertOk();
    $this->api('POST', 'branches', ['name' => 'Copy', 'code' => 'MAIN'], as: 'owner@sunrise.test')->assertStatus(422);
});

it('paginates, searches and caps lists', function () {
    $this->api('GET', 'members?per_page=2&sort=name', as: 'owner@sunrise.test')->assertOk()
        ->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 8)->assertJsonPath('data.0.name', 'Amit Yadav');
    $this->api('GET', 'members?q=pooja', as: 'owner@sunrise.test')->assertJsonCount(1, 'data');
    $this->api('GET', 'members?q=%25', as: 'owner@sunrise.test')->assertJsonCount(0, 'data'); // % is literal
    $this->api('GET', 'members?per_page=101', as: 'owner@sunrise.test')->assertStatus(422);
    $this->api('GET', 'members?sort=users.password', as: 'owner@sunrise.test')->assertOk();
});

it('shows each person only the dashboard blocks they may open', function () {
    expect($this->api('GET', 'dashboard', as: 'owner@sunrise.test')->json('data'))->toHaveKeys(['members', 'branches', 'subscription', 'setup'])
        ->and($this->api('GET', 'dashboard', as: 'teacher@sunrise.test')->json('data'))->toHaveKeys(['students', 'attendance'])->not->toHaveKeys(['members', 'branches', 'subscription', 'setup']);
});
