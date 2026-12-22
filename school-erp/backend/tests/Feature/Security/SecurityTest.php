<?php

declare(strict_types=1);

use App\Domain\Platform\Models\AuditLog;
use App\Support\Logging\RedactingTap;
use App\Support\Redactor;
use Illuminate\Log\Logger;
use Illuminate\Support\Facades\Route;
use Monolog\Handler\TestHandler;
use Monolog\Logger as MonologLogger;

it('sends security headers and a correlation id on every response, errors included', function () {
    foreach (['health' => 200, 'nope' => 404, 'auth/me' => 401] as $uri => $status) {
        $response = $this->api('GET', $uri)->assertStatus($status);

        foreach (['X-Content-Type-Options' => 'nosniff', 'X-Frame-Options' => 'DENY', 'Referrer-Policy' => 'strict-origin-when-cross-origin'] as $name => $value) {
            $response->assertHeader($name, $value);
        }

        expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")
            ->and($response->headers->get('X-Request-Id'))->toMatch('/^[0-9a-f-]{36}$/');
    }
});

it('returns problem+json and hides internals when something breaks', function () {
    Route::get('api/v1/_boom', fn () => throw new RuntimeException('SQLSTATE secret-table'));
    $response = $this->api('GET', '_boom')->assertStatus(500)->assertHeader('Content-Type', 'application/problem+json');
    expect($response->getContent())->not->toContain('SQLSTATE')->not->toContain('trace')
        ->and($response->json('correlation_id'))->toBe($response->headers->get('X-Request-Id'));
});

it('localises errors', function () {
    $this->withHeader('Accept-Language', 'hi');
    $this->api('GET', 'auth/me')->assertJsonPath('title', 'साइन इन ज़रूरी है');
    $this->api('POST', 'auth/login', ['email' => 'x'])->assertJsonPath('errors.password.0', 'पासवर्ड ज़रूरी है।');
});

it('allows only the web app origin', function () {
    $origin = fn (string $o) => $this->call('OPTIONS', '/api/v1/auth/login', server: [
        'HTTP_ORIGIN' => $o, 'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST', 'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'x-client',
    ])->headers->get('Access-Control-Allow-Origin');

    expect($origin('https://evil.test'))->not->toBe('https://evil.test')->not->toBe('*')
        ->and($origin(config('erp.frontend_url')))->toBe(config('erp.frontend_url'));
});

it('never logs passwords, tokens, emails or phone numbers (PRV-6 canary)', function () {
    $handler = new TestHandler;
    $monolog = new MonologLogger('test', [$handler]);
    (new RedactingTap)(new Logger($monolog));
    $monolog->error('Failed for zebra@school.test on 9876543210', [
        'password' => 'zebra-pass', 'nested' => ['mfa_secret' => 'zebra-mfa', 'note' => 'call +91 9876543210'],
        'exception' => new RuntimeException('Duplicate entry zebra@school.test'),
    ]);
    $line = json_encode($handler->getRecords()[0]->toArray());
    expect($line)->not->toContain('zebra')->not->toContain('9876543210');
});

it('redacts secrets in audit rows', function () {
    expect(Redactor::redact(['password' => 'x', 'nested' => ['token' => 'y'], 'city' => 'Jaunpur']))
        ->toBe(['password' => '[redacted]', 'nested' => ['token' => '[redacted]'], 'city' => 'Jaunpur']);
});

it('makes audit rows impossible to change or delete through the model', function () {
    $this->api('PUT', 'school/profile', ['city' => 'X'], as: 'owner@sunrise.test')->assertOk();
    $row = AuditLog::acrossSchools()->latest('id')->firstOrFail();
    expect(fn () => $row->update(['action' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class);
});

it('throttles writes', function () {
    $token = $this->tokenFor('owner@sunrise.test');

    foreach (range(1, 120) as $i) {
        $this->api('PATCH', 'auth/profile', ['locale' => 'en'], token: $token);
    }

    $this->api('PATCH', 'auth/profile', ['locale' => 'en'], token: $token)->assertStatus(429)->assertJsonPath('code', 'rate-limit');
});
