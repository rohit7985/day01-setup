<?php

declare(strict_types=1);

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Platform\Models\AuditLog;
use Database\Seeders\DemoSchoolsSeeder;

$login = ['email' => 'owner@sunrise.test', 'password' => DemoSchoolsSeeder::PASSWORD];

it('signs in, records the login and returns a working token', function () use ($login) {
    $token = $this->api('POST', 'auth/login', $login)->assertOk()->json('data.token');

    $this->api('GET', 'auth/me', token: $token)->assertOk()
        ->assertJsonPath('data.user.email', 'owner@sunrise.test')
        ->assertJsonPath('data.active_school.school.code', 'SUN')
        ->assertJsonPath('data.active_school.roles.0.slug', 'school_owner');

    expect($this->user('owner@sunrise.test')->last_login_at)->not->toBeNull()
        ->and($this->user('owner@sunrise.test')->password)->toStartWith('$argon2id$')
        ->and(AuditLog::acrossSchools()->where('action', 'auth.login')->exists())->toBeTrue();
});

it('gives the same answer for a wrong password, an unknown email and a disabled account', function () use ($login) {
    $this->user('teacher@sunrise.test')->forceFill(['status' => 'disabled'])->save();
    $strip = fn ($response) => collect($response->assertStatus(401)->json())->except('correlation_id')->all();

    $wrong = $strip($this->api('POST', 'auth/login', ['password' => 'wrong-password-1'] + $login));
    $unknown = $strip($this->api('POST', 'auth/login', ['email' => 'nobody@nowhere.test', 'password' => 'wrong-password-1']));
    $disabled = $strip($this->api('POST', 'auth/login', ['email' => 'teacher@sunrise.test'] + $login));

    expect($unknown)->toBe($wrong)->and($disabled)->toBe($wrong)->and($wrong['code'])->toBe('invalid-credentials');
});

it('locks an account after five failures, even from different addresses, and unlocks later', function () use ($login) {
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"]);
        $this->api('POST', 'auth/login', ['password' => 'wrong-password-1'] + $login)->assertStatus(401);
    }

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.99']);
    $locked = $this->api('POST', 'auth/login', $login)->assertStatus(429)->assertJsonPath('code', 'login-locked');
    expect((int) $locked->headers->get('Retry-After'))->toBeGreaterThan(800);

    $this->travel(16)->minutes();
    $this->api('POST', 'auth/login', $login)->assertOk();
});

it('limits failures from one address across many accounts', function () {
    foreach (range(1, 5) as $i) {
        $this->api('POST', 'auth/login', ['email' => "guess$i@nowhere.test", 'password' => 'wrong-password-1'])->assertStatus(401);
    }

    $this->api('POST', 'auth/login', ['email' => 'guess6@nowhere.test', 'password' => 'wrong-password-1'])->assertStatus(429);
});

it('does not count successful logins towards the address limit', function () {
    foreach (['owner', 'admin', 'principal', 'hr', 'accounts', 'teacher', 'parent'] as $person) {
        $this->api('POST', 'auth/login', ['email' => "$person@sunrise.test", 'password' => DemoSchoolsSeeder::PASSWORD])->assertOk();
    }
});

it('refuses an unverified email', function () use ($login) {
    $this->user('owner@sunrise.test')->forceFill(['email_verified_at' => null])->save();
    $this->api('POST', 'auth/login', $login)->assertForbidden()->assertJsonPath('code', 'email-unverified');
});

it('keeps the token out of the body for the web app and sets a hardened cookie', function () use ($login) {
    $response = $this->withHeader('X-Client', 'web')->postJson('/api/v1/auth/login', $login)->assertOk()->assertJsonPath('data.token', null);
    $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === 'erp_token');

    expect($cookie->isHttpOnly())->toBeTrue()->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe('strict')->and($cookie->getPath())->toBe('/api');
});

it('accepts the cookie for reads, and for writes only with the custom header', function () {
    $token = $this->tokenFor('owner@sunrise.test');
    $call = function (string $method, string $uri, array $server = []) use ($token) {
        $this->app['auth']->forgetGuards();

        return $this->call($method, $uri, [], ['erp_token' => $token], [], ['HTTP_ACCEPT' => 'application/json'] + $server);
    };

    $call('GET', '/api/v1/auth/me')->assertOk();
    $call('POST', '/api/v1/auth/logout-all')->assertStatus(401);
    $call('POST', '/api/v1/auth/logout-all', ['HTTP_X_CLIENT' => 'web'])->assertNoContent();
    $call('GET', '/api/v1/auth/me')->assertStatus(401);
});

it('signs out one session or all of them', function () {
    [$a, $b, $c] = [$this->tokenFor('owner@sunrise.test'), $this->tokenFor('owner@sunrise.test'), $this->tokenFor('owner@sunrise.test')];

    $this->api('POST', 'auth/logout', token: $a)->assertNoContent();
    $this->api('GET', 'auth/me', token: $a)->assertStatus(401);
    $this->api('GET', 'auth/me', token: $b)->assertOk();

    $this->api('POST', 'auth/logout-all', token: $b)->assertNoContent();
    $this->api('GET', 'auth/me', token: $c)->assertStatus(401);
});

it('stops honouring a token after it expires', function () {
    $token = $this->tokenFor('owner@sunrise.test');
    $this->travel(61)->minutes();
    $this->api('GET', 'auth/me', token: $token)->assertStatus(401);
});

it('lists own sessions only and cannot revoke someone else\'s', function () {
    $mine = $this->tokenFor('owner@sunrise.test');
    $this->tokenFor('owner@greenvalley.test');
    $theirs = PersonalAccessToken::query()->where('tokenable_id', $this->user('owner@greenvalley.test')->id)->firstOrFail();

    expect($this->api('GET', 'auth/tokens', token: $mine)->assertOk()->json('data'))->toHaveCount(1);
    $this->api('DELETE', 'auth/tokens/'.$theirs->id, token: $mine)->assertNotFound();
    expect($theirs->fresh())->not->toBeNull();
});

it('cuts off a disabled account at once', function () {
    $token = $this->tokenFor('owner@sunrise.test');
    $this->user('owner@sunrise.test')->forceFill(['status' => 'disabled'])->save();
    $this->api('GET', 'auth/me', token: $token)->assertStatus(401);
});
