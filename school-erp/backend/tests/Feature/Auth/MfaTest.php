<?php

declare(strict_types=1);

use Database\Seeders\DemoSchoolsSeeder;
use PragmaRX\Google2FA\Google2FA;

$admin = ['email' => DemoSchoolsSeeder::PLATFORM_ADMIN, 'password' => DemoSchoolsSeeder::PASSWORD];
$code = fn (string $secret): string => app(Google2FA::class)->getCurrentOtp($secret);

it('gives an unenrolled platform admin a session that can only enrol MFA', function () use ($admin, $code) {
    $login = $this->api('POST', 'auth/login', $admin)->assertOk()->assertJsonPath('data.mfa_setup_required', true);
    $setupToken = $login->json('data.token');

    foreach ([['GET', 'platform/dashboard'], ['GET', 'auth/tokens'], ['POST', 'auth/logout-all'], ['GET', 'dashboard']] as [$method, $uri]) {
        $this->api($method, $uri, token: $setupToken)->assertForbidden()->assertJsonPath('code', 'mfa-setup-required');
    }

    $secret = $this->api('POST', 'auth/mfa/setup', token: $setupToken)->assertOk()->json('data.secret');
    $this->api('POST', 'auth/mfa/enable', ['code' => '000000'], token: $setupToken)->assertStatus(422);
    $enabled = $this->api('POST', 'auth/mfa/enable', ['code' => $code($secret)], token: $setupToken)->assertOk();

    expect($enabled->json('data.recovery_codes'))->toHaveCount(8);
    $this->api('GET', 'platform/dashboard', token: $enabled->json('data.token'))->assertOk();
    $this->api('GET', 'auth/me', token: $setupToken)->assertStatus(401);
});

it('blocks the platform console for a full session without MFA', function () {
    $this->api('GET', 'platform/dashboard', as: DemoSchoolsSeeder::PLATFORM_ADMIN)
        ->assertForbidden()->assertJsonPath('code', 'mfa-setup-required');
});

it('asks for a code once MFA is on, and refuses a replayed code', function () use ($code) {
    $login = ['email' => 'owner@sunrise.test', 'password' => DemoSchoolsSeeder::PASSWORD];
    $token = $this->tokenFor('owner@sunrise.test');
    $secret = $this->api('POST', 'auth/mfa/setup', token: $token)->json('data.secret');
    $this->api('POST', 'auth/mfa/enable', ['code' => $code($secret)], token: $token)->assertOk();

    $this->api('POST', 'auth/login', $login)->assertStatus(401)->assertJsonPath('code', 'mfa-required');
    // The enrolment code is already spent.
    $this->api('POST', 'auth/login', $login + ['mfa_code' => $code($secret)])->assertStatus(401)->assertJsonPath('code', 'mfa-invalid');

    // google2fa reads the real clock, so move the stored step back instead of travelling in time.
    $this->user('owner@sunrise.test')->forceFill(['mfa_last_step' => intdiv(time(), 30) - 5])->save();
    $next = $code($secret);
    $this->api('POST', 'auth/login', $login + ['mfa_code' => $next])->assertOk();
    $this->api('POST', 'auth/login', $login + ['mfa_code' => $next])->assertStatus(401);
});

it('accepts each recovery code once', function () use ($code) {
    $login = ['email' => 'owner@sunrise.test', 'password' => DemoSchoolsSeeder::PASSWORD];
    $token = $this->tokenFor('owner@sunrise.test');
    $secret = $this->api('POST', 'auth/mfa/setup', token: $token)->json('data.secret');
    $recovery = $this->api('POST', 'auth/mfa/enable', ['code' => $code($secret)], token: $token)->json('data.recovery_codes.0');

    $this->api('POST', 'auth/login', $login + ['recovery_code' => $recovery])->assertOk();
    $this->api('POST', 'auth/login', $login + ['recovery_code' => $recovery])->assertStatus(401);
});

it('stores the secret encrypted and recovery codes hashed', function () use ($code) {
    $token = $this->tokenFor('owner@sunrise.test');
    $secret = $this->api('POST', 'auth/mfa/setup', token: $token)->json('data.secret');
    $recovery = $this->api('POST', 'auth/mfa/enable', ['code' => $code($secret)], token: $token)->json('data.recovery_codes.0');
    $row = DB::table('users')->where('email', 'owner@sunrise.test')->first();

    expect($row->mfa_secret)->not->toContain($secret)->and($row->mfa_recovery_codes)->not->toContain($recovery);
});

it('needs the password to turn MFA off, and never allows it for platform admins', function () {
    $token = $this->platformToken();
    $this->api('POST', 'auth/mfa/disable', ['password' => DemoSchoolsSeeder::PASSWORD], token: $token)
        ->assertForbidden()->assertJsonPath('code', 'mfa-mandatory');

    $this->user('owner@sunrise.test')->forceFill(['mfa_enabled' => true, 'mfa_secret' => 'ABCDEFGHABCDEFGH'])->save();
    $this->api('POST', 'auth/mfa/disable', ['password' => 'wrong-password-1'], as: 'owner@sunrise.test')->assertStatus(422);
    $this->api('POST', 'auth/mfa/disable', ['password' => DemoSchoolsSeeder::PASSWORD], as: 'owner@sunrise.test')->assertNoContent();
    expect($this->user('owner@sunrise.test')->mfa_enabled)->toBeFalse();
});
