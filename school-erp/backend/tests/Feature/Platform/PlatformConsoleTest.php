<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Platform\Models\SupportAccessGrant;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Models\SubscriptionPlan;
use App\Notifications\InvitationNotification;
use Database\Seeders\DemoSchoolsSeeder;
use Illuminate\Support\Facades\Notification;

$school = fn (array $over = []): array => $over + [
    'name' => 'Riverside Academy', 'board' => 'icse', 'billing_cycle' => 'monthly',
    'plan_id' => SubscriptionPlan::query()->where('code', 'professional')->value('id'),
    'owner' => ['name' => 'Farah Ali', 'email' => 'farah@riverside.test'],
];

it('onboards a school end to end: create, invite, set up, activate', function () use ($school) {
    Notification::fake();
    $platform = $this->platformToken();
    $created = $this->api('POST', 'platform/schools', $school(), token: $platform)->assertCreated()->assertJsonPath('data.status', 'onboarding');
    $id = $created->json('data.id');

    expect($created->json('data.code'))->toMatch('/^RA\d{4}$/')
        ->and(Role::forSchool($id)->count())->toBe(16)
        ->and(Subscription::acrossSchools()->where('school_id', $id)->value('status'))->toBe('trial')
        ->and(DB::table('school_branches')->where('school_id', $id)->count())->toBe(1);

    $token = '';
    Notification::assertSentOnDemand(InvitationNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });
    $this->api('POST', 'auth/accept-invite', ['token' => $token, 'password' => 'Lotus-Pond-4821'])->assertCreated();
    $owner = $this->api('POST', 'auth/login', ['email' => 'farah@riverside.test', 'password' => 'Lotus-Pond-4821'])->json('data.token');

    $this->api('POST', 'school/setup/complete', token: $owner)->assertStatus(409)->assertJsonPath('code', 'setup-incomplete');
    $this->api('PUT', 'school/profile', [
        'address_line1' => '1 River Road', 'city' => 'Jaunpur', 'state' => 'Uttar Pradesh', 'pin_code' => '222001', 'contact_phone' => '9000000001',
    ], token: $owner)->assertOk();
    $this->api('PUT', 'school/settings', ['settings' => ['working_days' => ['mon', 'tue', 'wed', 'thu', 'fri']]], token: $owner)->assertOk();
    $this->api('POST', 'school/setup/complete', token: $owner)->assertOk()->assertJsonPath('data.status', 'active');
    $this->api('POST', 'school/setup/complete', token: $owner)->assertOk(); // repeatable
});

it('rolls everything back when onboarding fails', function () use ($school) {
    $before = School::query()->count();
    $this->api('POST', 'platform/schools', $school(['owner' => ['name' => 'X', 'email' => 'not-an-email']]), token: $this->platformToken())->assertStatus(422);
    expect(School::query()->count())->toBe($before);
});

it('generates distinct codes and slugs for schools with the same name', function () use ($school) {
    Notification::fake();
    $platform = $this->platformToken();
    $a = $this->api('POST', 'platform/schools', $school(), token: $platform)->json('data');
    $b = $this->api('POST', 'platform/schools', $school(), token: $platform)->json('data');
    expect($a['code'])->not->toBe($b['code'])->and($a['slug'])->not->toBe($b['slug']);
});

it('suspends and resumes a school without ending its data or sessions', function () {
    $platform = $this->platformToken();
    $member = $this->tokenFor('owner@sunrise.test');
    $id = $this->sunrise()->id;

    $this->api('POST', "platform/schools/$id/suspend", token: $platform)->assertStatus(422);
    $this->api('POST', "platform/schools/$id/suspend", ['reason' => 'Payment dispute'], token: $platform)->assertOk();
    $this->api('GET', 'dashboard', token: $member)->assertForbidden()->assertJsonPath('code', 'school-suspended');
    $this->api('GET', 'dashboard', as: 'owner@greenvalley.test')->assertOk();
    $this->api('POST', "platform/schools/$id/suspend", ['reason' => 'Payment dispute'], token: $platform)->assertStatus(409);

    $this->api('POST', "platform/schools/$id/resume", token: $platform)->assertOk();
    $this->api('GET', 'dashboard', token: $member)->assertOk();
    expect(AuditLog::acrossSchools()->whereIn('action', ['school.suspended', 'school.activated'])->where('school_id', $id)->count())->toBe(2);
});

it('computes monthly recurring revenue exactly and reports unpriced subscriptions', function () {
    $platform = $this->platformToken();
    $end = now()->addYear()->toDateString();
    $this->api('PUT', "platform/schools/{$this->sunrise()->id}/subscription", ['status' => 'active', 'billing_cycle' => 'annual', 'price' => '10000.00', 'current_period_end' => $end], token: $platform)->assertOk();
    $this->api('PUT', "platform/schools/{$this->greenValley()->id}/subscription", ['status' => 'active', 'billing_cycle' => 'monthly', 'price' => '499.50', 'current_period_end' => $end], token: $platform)->assertOk();

    $this->api('GET', 'platform/dashboard', token: $platform)->assertOk()
        ->assertJsonPath('data.monthly_recurring_revenue', '1332.83') // 10000/12 + 499.50
        ->assertJsonPath('data.subscriptions_without_price', 0)->assertJsonPath('data.schools.total', 2);

    $this->api('PUT', "platform/schools/{$this->greenValley()->id}/subscription", ['price' => null], token: $platform)->assertOk();
    $this->api('GET', 'platform/dashboard', token: $platform)->assertJsonPath('data.monthly_recurring_revenue', '833.33')->assertJsonPath('data.subscriptions_without_price', 1);
});

it('edits plans without changing prices already agreed', function () {
    $platform = $this->platformToken();
    $this->api('PUT', "platform/schools/{$this->greenValley()->id}/subscription", ['price' => '6000.00'], token: $platform)->assertOk();
    $plan = SubscriptionPlan::query()->where('code', 'starter')->firstOrFail();
    $this->api('PUT', "platform/plans/{$plan->id}", ['price_annual' => '9999.00', 'modules' => ['students', 'fees']], token: $platform)
        ->assertOk()->assertJsonPath('data.modules', ['fees', 'students'])->assertJsonPath('data.price_annual', '9999.00');
    $this->api('PUT', "platform/plans/{$plan->id}", ['price_annual' => '12.345'], token: $platform)->assertStatus(422);
    expect(Subscription::acrossSchools()->where('school_id', $this->greenValley()->id)->value('price'))->toBe('6000.00');
});

it('gives platform admins no access to a school without a grant', function () {
    $user = $this->user(DemoSchoolsSeeder::PLATFORM_ADMIN);
    $user->forceFill(['mfa_enabled' => true])->save();
    $this->api('GET', 'members', token: $this->tokenFor($user->email, $this->sunrise()))->assertForbidden();
});

it('makes support access explicit, read-only, limited, time-boxed and audited (R-SUP)', function () {
    $platform = $this->platformToken();
    $request = ['school_id' => $this->sunrise()->id, 'permissions' => ['member.view'], 'justification' => 'Ticket 42: member list is empty', 'ttl_minutes' => 30];

    $this->api('POST', 'platform/support-access-grants', ['permissions' => ['student.view']] + $request, token: $platform)->assertStatus(422);
    $this->api('POST', 'platform/support-access-grants', ['ttl_minutes' => 9999] + $request, token: $platform)->assertStatus(422);
    $id = $this->api('POST', 'platform/support-access-grants', $request, token: $platform)->assertCreated()->json('data.id');
    $this->api('POST', "platform/support-access-grants/$id/activate", token: $platform)->assertOk();

    $this->api('GET', 'members', token: $platform)->assertOk()->assertHeader('X-Support-Grant');
    $this->api('GET', 'school/settings', token: $platform)->assertForbidden(); // not in the grant
    $this->api('POST', 'support-tickets', ['subject' => 'x', 'body' => 'x'], token: $platform)->assertForbidden()->assertJsonPath('code', 'support-read-only');

    // The school's owner can see who looked, and why.
    $trail = collect($this->api('GET', 'audit-logs?per_page=100', as: 'owner@sunrise.test')->json('data'));
    expect($trail->where('action', 'support.access'))->toHaveCount(3)
        ->and($trail->firstWhere('action', 'support.granted')['after']['justification'])->toContain('Ticket 42');

    $this->travel(31)->minutes();
    $this->api('GET', 'members', token: $platform)->assertForbidden()->assertJsonPath('code', 'no-active-school');
});

it('ends support access when the grant is revoked', function () {
    $platform = $this->platformToken();
    $grant = SupportAccessGrant::query()->create([
        'school_id' => $this->sunrise()->id, 'granted_to_user_id' => $this->user('admin@platform.test')->id, 'granted_by' => 1,
        'permissions' => ['member.view'], 'justification' => 'Checking a report', 'expires_at' => now()->addHour(),
    ]);
    $this->api('POST', "platform/support-access-grants/{$grant->id}/activate", token: $platform)->assertOk();
    $this->api('DELETE', "platform/support-access-grants/{$grant->id}", token: $platform)->assertNoContent();
    $this->api('GET', 'members', token: $platform)->assertForbidden();
    $this->api('POST', "platform/support-access-grants/{$grant->id}/activate", token: $platform)->assertForbidden()->assertJsonPath('code', 'support-grant-expired');
});

it('handles a support ticket from both sides', function () {
    $platform = $this->platformToken();
    $id = $this->api('POST', 'support-tickets', ['subject' => 'Logo missing', 'body' => 'It does not show.'], as: 'admin@sunrise.test')->assertCreated()->json('data.id');
    $this->api('GET', 'platform/tickets', token: $platform)->assertOk()->assertJsonPath('data.0.school.name', 'Sunrise Public School');
    $this->api('PATCH', "platform/tickets/$id", ['status' => 'resolved', 'resolution_note' => 'Fixed.'], token: $platform)->assertOk();
    $this->api('GET', 'support-tickets', as: 'admin@sunrise.test')->assertJsonPath('data.0.status', 'resolved')->assertJsonPath('data.0.resolution_note', 'Fixed.');
});

it('reports component health to platform admins and only up/down to the public', function () {
    $this->api('GET', 'platform/health', token: $this->platformToken())->assertOk()
        ->assertJsonPath('data.checks.database.ok', true)->assertJsonPath('data.checks.scheduler.ok', false);
    $this->api('GET', 'health')->assertOk()->assertExactJson(['data' => ['status' => 'ok']]);
});

it('creates a platform admin from the console only, with a strong password', function () {
    $this->artisan('platform:create-admin', ['email' => 'ops@platform.test', 'name' => 'Ops'])
        ->expectsQuestion('Password (12+ characters)', 'password')->assertFailed();
    $this->artisan('platform:create-admin', ['email' => 'ops@platform.test', 'name' => 'Ops'])
        ->expectsQuestion('Password (12+ characters)', 'Lotus-Pond-4821')->assertSuccessful();
    expect($this->user('ops@platform.test')->isPlatformAdmin())->toBeTrue();
});
