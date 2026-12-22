<?php

declare(strict_types=1);

namespace Tests;

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Support\Tokens;
use App\Domain\Tenancy\Models\School;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\DemoSchoolsSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;
use PragmaRX\Google2FA\Google2FA;

abstract class TestCase extends BaseTestCase
{
    /** Demo schools are seeded once, outside the per-test transaction. */
    protected bool $seed = true;

    public function sunrise(): School
    {
        return School::query()->where('slug', DemoSchoolsSeeder::SUNRISE)->firstOrFail();
    }

    public function greenValley(): School
    {
        return School::query()->where('slug', DemoSchoolsSeeder::GREEN_VALLEY)->firstOrFail();
    }

    public function user(string $email): User
    {
        return User::query()->where('email', $email)->firstOrFail();
    }

    public function membership(string $email, School $school): SchoolMembership
    {
        return SchoolMembership::acrossSchools()->where('school_id', $school->id)
            ->where('user_id', $this->user($email)->id)->firstOrFail();
    }

    public function role(School $school, string $slug): Role
    {
        return Role::forSchool($school->id)->where('name', $slug)->firstOrFail();
    }

    /** A real token for a demo user, optionally with a chosen active school. */
    public function tokenFor(string $email, ?School $school = null): string
    {
        $user = $this->user($email);
        $token = $user->createToken('test', [Tokens::ACCESS], now()->addHour());
        $token->accessToken->forceFill([
            'active_school_id' => $school->id ?? $user->memberships()->orderBy('id')->value('school_id'),
        ])->save();

        return $token->plainTextToken;
    }

    /** One API call as a demo user, with no state carried over from earlier calls. */
    public function api(string $method, string $uri, array $data = [], ?string $as = null, ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        app(TenantContext::class)->clear();
        $token ??= $as === null ? null : $this->tokenFor($as);

        return $this->json($method, '/api/v1/'.ltrim($uri, '/'), $data, $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    /** Platform admin with MFA already enrolled. */
    public function platformToken(): string
    {
        $user = $this->user(DemoSchoolsSeeder::PLATFORM_ADMIN);
        $user->forceFill(['mfa_enabled' => true, 'mfa_secret' => app(Google2FA::class)->generateSecretKey()])->save();

        return $this->tokenFor(DemoSchoolsSeeder::PLATFORM_ADMIN);
    }

    /** @template T @param callable(): T $callback @return T */
    public function inSchool(School $school, callable $callback): mixed
    {
        return app(TenantContext::class)->runFor($school->id, $callback);
    }
}
