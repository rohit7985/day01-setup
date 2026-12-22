<?php

declare(strict_types=1);

use App\Notifications\ResetPasswordNotification;
use Database\Seeders\DemoSchoolsSeeder;
use Illuminate\Support\Facades\Notification;

const NEW_PASSWORD = 'Monsoon-River-77';

/** Request a reset and capture the emailed token. */
function resetToken($test): string
{
    Notification::fake();
    $test->api('POST', 'auth/password/forgot', ['email' => 'owner@sunrise.test'])->assertStatus(202);
    $token = '';
    Notification::assertSentTo($test->user('owner@sunrise.test'), ResetPasswordNotification::class, function ($n) use (&$token) {
        $token = $n->token;

        return true;
    });

    return $token;
}

it('answers the same for known and unknown emails', function () {
    Notification::fake();
    $known = $this->api('POST', 'auth/password/forgot', ['email' => 'owner@sunrise.test'])->assertStatus(202)->json();
    $unknown = $this->api('POST', 'auth/password/forgot', ['email' => 'nobody@nowhere.test'])->assertStatus(202)->json();
    expect($unknown)->toBe($known);
    Notification::assertCount(1);
});

it('resets once, signs out every session and then refuses the same link', function () {
    $session = $this->tokenFor('owner@sunrise.test');
    $data = ['email' => 'owner@sunrise.test', 'token' => resetToken($this), 'password' => NEW_PASSWORD];

    $this->api('POST', 'auth/password/reset', $data)->assertNoContent();
    $this->api('GET', 'auth/me', token: $session)->assertStatus(401);
    $this->api('POST', 'auth/login', ['email' => 'owner@sunrise.test', 'password' => NEW_PASSWORD])->assertOk();
    $this->api('POST', 'auth/password/reset', $data)->assertStatus(422)->assertJsonStructure(['errors' => ['token']]);
});

it('refuses an expired link and a link for another account', function () {
    $token = resetToken($this);
    $this->api('POST', 'auth/password/reset', ['email' => 'owner@greenvalley.test', 'token' => $token, 'password' => NEW_PASSWORD])->assertStatus(422);
    $this->travel(61)->minutes();
    $this->api('POST', 'auth/password/reset', ['email' => 'owner@sunrise.test', 'token' => $token, 'password' => NEW_PASSWORD])->assertStatus(422);
});

it('puts the token in the URL fragment, never in the query string', function () {
    $mail = (new ResetPasswordNotification('abc'))->toMail($this->user('owner@sunrise.test'));
    expect($mail->actionUrl)->toContain('/reset-password#token=abc')->not->toContain('?');
});

it('rejects weak passwords', function (string $password) {
    $this->api('POST', 'auth/password/change', ['current_password' => DemoSchoolsSeeder::PASSWORD, 'password' => $password], as: 'owner@sunrise.test')
        ->assertStatus(422)->assertJsonStructure(['errors' => ['password']]);
})->with(['short' => 'Ab1!xyz', 'common' => 'Password@123', 'own name' => 'AnitaVerma12', 'repeated' => 'aaaaaaaaaaaaaa']);

it('changes the password, keeps this session and ends the others', function () {
    [$mine, $other] = [$this->tokenFor('owner@sunrise.test'), $this->tokenFor('owner@sunrise.test')];
    $this->api('POST', 'auth/password/change', ['current_password' => 'wrong-password-1', 'password' => NEW_PASSWORD], token: $mine)->assertStatus(422);
    $this->api('POST', 'auth/password/change', ['current_password' => DemoSchoolsSeeder::PASSWORD, 'password' => NEW_PASSWORD], token: $mine)->assertNoContent();
    $this->api('GET', 'auth/me', token: $mine)->assertOk();
    $this->api('GET', 'auth/me', token: $other)->assertStatus(401);
});
