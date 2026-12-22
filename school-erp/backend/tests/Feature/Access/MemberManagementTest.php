<?php

declare(strict_types=1);

use App\Domain\Identity\Jobs\SendInvitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Identity\Support\RoleAssignment;
use App\Domain\Platform\Models\AuditLog;
use App\Notifications\InvitationNotification;
use App\Support\Http\ProblemException;
use Database\Seeders\DemoSchoolsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

/** Invite someone and return the token from the email. */
function invitationToken($test, string $email, string $role = 'librarian'): string
{
    Notification::fake();
    $test->api('POST', 'invitations', [
        'name' => 'Nisha Khan', 'email' => $email, 'role_ids' => [$test->role($test->sunrise(), $role)->id],
    ], as: 'owner@sunrise.test')->assertCreated();
    $token = '';
    Notification::assertSentOnDemand(InvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    return $token;
}

it('invites, accepts and signs in a new member with the chosen role', function () {
    $token = invitationToken($this, 'Nisha@Sunrise.test');
    expect(DB::table('user_invitations')->value('token_hash'))->toBe(hash('sha256', $token));

    $this->api('POST', 'auth/invitations/preview', ['token' => $token])->assertOk()
        ->assertJsonPath('data.school', 'Sunrise Public School')->assertJsonPath('data.existing_account', false);
    $this->api('POST', 'auth/accept-invite', ['token' => $token, 'password' => 'Password@123'])->assertStatus(422);
    $this->api('POST', 'auth/accept-invite', ['token' => $token, 'password' => 'Lotus-Pond-4821'])->assertCreated();

    $session = $this->api('POST', 'auth/login', ['email' => 'nisha@sunrise.test', 'password' => 'Lotus-Pond-4821'])->assertOk()->json('data.token');
    $this->api('GET', 'auth/me', token: $session)->assertJsonPath('data.active_school.roles.0.slug', 'librarian');

    // The link is spent.
    $this->api('POST', 'auth/accept-invite', ['token' => $token, 'password' => 'Lotus-Pond-4821'])->assertNotFound();
});

it('expires invitations after seven days and kills the old link on resend', function () {
    $old = invitationToken($this, 'nisha@sunrise.test');
    $this->travel(8)->days();
    $this->api('POST', 'auth/invitations/preview', ['token' => $old])->assertNotFound();

    $id = UserInvitation::acrossSchools()->firstOrFail()->id;
    $this->api('POST', "invitations/$id/resend", as: 'owner@sunrise.test')->assertOk()->assertJsonPath('data.state', 'pending');
    $this->api('POST', 'auth/invitations/preview', ['token' => $old])->assertNotFound();
});

it('cannot be used to take over an existing account', function () {
    $token = invitationToken($this, 'teacher@greenvalley.test');
    $before = $this->user('teacher@greenvalley.test')->password;

    $this->api('POST', 'auth/accept-invite', ['token' => $token, 'password' => 'Attacker-Choice-1'])->assertStatus(422);
    expect($this->user('teacher@greenvalley.test')->password)->toBe($before);

    $this->api('POST', 'auth/accept-invite', ['token' => $token, 'password' => DemoSchoolsSeeder::PASSWORD])->assertCreated();
    expect($this->api('GET', 'auth/me', as: 'teacher@greenvalley.test')->json('data.schools'))->toHaveCount(2);
});

it('does not reveal that an email is registered in another school', function () {
    Queue::fake();
    $this->api('POST', 'invitations', [
        'name' => 'X', 'email' => 'owner@greenvalley.test', 'role_ids' => [$this->role($this->sunrise(), 'librarian')->id],
    ], as: 'owner@sunrise.test')->assertCreated();
    Queue::assertPushed(SendInvitation::class);
});

it('refuses duplicate members and duplicate pending invitations', function () {
    invitationToken($this, 'nisha@sunrise.test');
    $role = ['name' => 'X', 'role_ids' => [$this->role($this->sunrise(), 'librarian')->id]];
    $this->api('POST', 'invitations', ['email' => 'nisha@sunrise.test'] + $role, as: 'owner@sunrise.test')->assertStatus(422);
    $this->api('POST', 'invitations', ['email' => 'teacher@sunrise.test'] + $role, as: 'owner@sunrise.test')->assertStatus(422);
});

it('limits who can hand out which role', function (string $actor, string $role, int $status) {
    Queue::fake();
    $this->api('POST', 'invitations', [
        'name' => 'X', 'email' => 'new@sunrise.test', 'role_ids' => [$this->role($this->sunrise(), $role)->id],
    ], as: $actor)->assertStatus($status);
})->with([
    'owner → owner' => ['owner@sunrise.test', 'school_owner', 201],
    'admin → owner' => ['admin@sunrise.test', 'school_owner', 422],
    'admin → principal' => ['admin@sunrise.test', 'principal', 201],
    'principal → class teacher' => ['principal@sunrise.test', 'class_teacher', 201],
    'principal → accountant' => ['principal@sunrise.test', 'accountant', 422],
    'teacher → anyone' => ['teacher@sunrise.test', 'student', 403],
]);

it('refuses roles that belong to another school or to the platform', function () {
    foreach ([$this->role($this->greenValley(), 'librarian')->id, Role::query()->whereNull('school_id')->value('id')] as $roleId) {
        $this->api('POST', 'invitations', ['name' => 'X', 'email' => 'x@x.test', 'role_ids' => [$roleId]], as: 'owner@sunrise.test')->assertStatus(422);
    }
});

it('changes roles, ends that person\'s sessions in this school and writes an audit row', function () {
    $session = $this->tokenFor('teacher@sunrise.test');
    $id = $this->membership('teacher@sunrise.test', $this->sunrise())->id;

    $this->api('PUT', "members/$id/roles", ['role_ids' => [$this->role($this->sunrise(), 'librarian')->id]], as: 'admin@sunrise.test')
        ->assertOk()->assertJsonPath('data.roles.0.slug', 'librarian');
    $this->api('GET', 'auth/me', token: $session)->assertStatus(401);

    $log = AuditLog::acrossSchools()->where('action', 'member.roles_changed')->firstOrFail();
    expect($log->before_json)->toBe(['roles' => ['class_teacher']])->and($log->after_json)->toBe(['roles' => ['librarian']])
        ->and($log->actor_user_id)->toBe($this->user('admin@sunrise.test')->id)->and($log->school_id)->toBe($this->sunrise()->id);
});

it('keeps sessions in other schools when access to one school ends', function () {
    $green = $this->tokenFor(DemoSchoolsSeeder::SHARED_USER, $this->greenValley());
    $sun = $this->tokenFor(DemoSchoolsSeeder::SHARED_USER, $this->sunrise());
    $id = $this->membership(DemoSchoolsSeeder::SHARED_USER, $this->sunrise())->id;

    $this->api('PUT', "members/$id/status", ['status' => 'suspended'], as: 'owner@sunrise.test')->assertOk();
    $this->api('GET', 'dashboard', token: $sun)->assertStatus(401);
    $this->api('GET', 'dashboard', token: $green)->assertOk();
});

it('stops people changing their own access or that of someone above them', function () {
    $own = $this->membership('admin@sunrise.test', $this->sunrise())->id;
    $owner = $this->membership('owner@sunrise.test', $this->sunrise())->id;
    $body = ['role_ids' => [$this->role($this->sunrise(), 'hr_manager')->id]];

    $this->api('PUT', "members/$own/roles", $body, as: 'admin@sunrise.test')->assertForbidden()->assertJsonPath('code', 'own-membership');
    $this->api('PUT', "members/$owner/roles", $body, as: 'admin@sunrise.test')->assertForbidden();
    $this->api('PUT', "members/$owner/status", ['status' => 'suspended'], as: 'admin@sunrise.test')->assertForbidden();
});

it('never leaves a school without an active owner', function () {
    $assignment = app(RoleAssignment::class);
    $this->inSchool($this->sunrise(), function () use ($assignment) {
        expect(fn () => $assignment->ensureAnotherOwner($this->user('owner@sunrise.test')->id))
            ->toThrow(ProblemException::class, 'last-owner');
        $assignment->sync($this->user('admin@sunrise.test')->id, Role::query()->whereKey($this->role($this->sunrise(), 'school_owner')->id)->get());
        $assignment->ensureAnotherOwner($this->user('owner@sunrise.test')->id);
    });
});

it('manages custom roles within the rules', function () {
    $make = fn (array $permissions, string $as) => $this->api('POST', 'roles', ['display_name' => 'Sports Desk', 'permissions' => $permissions], as: $as);

    $make([], 'owner@sunrise.test')->assertStatus(422);
    $make(['platform.schools.view'], 'owner@sunrise.test')->assertStatus(422);
    $make(['made.up'], 'owner@sunrise.test')->assertStatus(422);
    $make(['audit.export'], 'admin@sunrise.test')->assertStatus(422);
    $id = $make(['student.view', 'audit.view'], 'owner@sunrise.test')->assertCreated()->json('data.id');
    $make(['student.view'], 'owner@sunrise.test')->assertStatus(422); // same name

    // An admin may neither edit away nor hand out an owner-only grant.
    $this->api('PATCH', "roles/$id", ['permissions' => ['student.view']], as: 'admin@sunrise.test')->assertStatus(422);
    $member = $this->membership('teacher@sunrise.test', $this->sunrise())->id;
    $this->api('PUT', "members/$member/roles", ['role_ids' => [$id]], as: 'admin@sunrise.test')->assertStatus(422);

    $this->api('PUT', "members/$member/roles", ['role_ids' => [$id]], as: 'owner@sunrise.test')->assertOk();
    $this->api('GET', 'audit-logs', as: 'teacher@sunrise.test')->assertOk();
    $this->api('PATCH', "roles/$id", ['permissions' => ['student.view']], as: 'owner@sunrise.test')->assertOk();
    $this->api('GET', 'audit-logs', as: 'teacher@sunrise.test')->assertForbidden(); // cache was flushed

    $this->api('DELETE', "roles/$id", as: 'owner@sunrise.test')->assertStatus(409)->assertJsonPath('code', 'role-in-use');
});

it('lets default roles be renamed but not redefined or deleted', function () {
    $id = $this->role($this->sunrise(), 'librarian')->id;
    $this->api('PATCH', "roles/$id", ['display_name' => 'Library Head'], as: 'owner@sunrise.test')->assertOk()->assertJsonPath('data.slug', 'librarian');
    $this->api('PATCH', "roles/$id", ['permissions' => ['student.view']], as: 'owner@sunrise.test')->assertStatus(409);
    $this->api('DELETE', "roles/$id", as: 'owner@sunrise.test')->assertStatus(409);
});
