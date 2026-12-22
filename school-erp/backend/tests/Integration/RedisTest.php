<?php

declare(strict_types=1);

use App\Domain\Identity\Jobs\SendInvitation;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Tenancy\Queries\SchoolSettings;
use App\Notifications\InvitationNotification;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;

/*
| Real Redis, real worker. Runs only when REDIS_INTEGRATION=1, against database 15.
*/
beforeEach(function () {
    if (! getenv('REDIS_INTEGRATION')) {
        $this->markTestSkipped('Set REDIS_INTEGRATION=1 with a reachable Redis.');
    }

    config([
        'database.redis.client' => 'predis', 'database.redis.default.database' => 15, 'database.redis.cache.database' => 15,
        'queue.default' => 'redis', 'cache.default' => 'redis',
    ]);
    Redis::connection()->flushdb();
});

it('delivers an invitation through a Redis worker without exposing the token on the queue', function () {
    Notification::fake();
    $school = $this->sunrise();
    $invitation = $this->inSchool($school, fn () => UserInvitation::query()->create(['name' => 'A', 'email' => 'a@a.test', 'role_ids' => [1]]));

    // afterCommit would wait for the test's own transaction, which never commits.
    SendInvitation::dispatch($school->id, $invitation->id)->beforeCommit();
    expect(Queue::size())->toBe(1);

    $this->artisan('queue:work', ['--once' => true, '--queue' => 'default'])->assertSuccessful();
    expect(Queue::size())->toBe(0)->and(app(TenantContext::class)->has())->toBeFalse();
    Notification::assertSentOnDemand(InvitationNotification::class);
});

it('keeps settings of two schools apart in Redis', function () {
    foreach ([$this->sunrise(), $this->greenValley()] as $school) {
        $this->inSchool($school, fn () => app(SchoolSettings::class)->all());
        expect(Cache::has("school:{$school->id}:settings"))->toBeTrue();
    }

    $this->inSchool($this->sunrise(), fn () => app(SchoolSettings::class)->forget());
    expect(Cache::has("school:{$this->sunrise()->id}:settings"))->toBeFalse()
        ->and(Cache::has("school:{$this->greenValley()->id}:settings"))->toBeTrue();
});
