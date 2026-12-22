<?php

declare(strict_types=1);

use App\Domain\Tenancy\Actions\SubscriptionLedger;
use App\Domain\Tenancy\Models\Subscription;
use App\Domain\Tenancy\Models\SubscriptionEvent;

$of = fn ($school): Subscription => Subscription::acrossSchools()->with('plan')->where('school_id', $school->id)->firstOrFail();

it('moves trial → past due → expired by date, and records each step', function () use ($of) {
    $ledger = app(SubscriptionLedger::class);
    expect($ledger->advanceAll())->toBe(0);

    $this->travel(31)->days();
    expect($ledger->advanceAll())->toBe(2)->and($of($this->sunrise())->status)->toBe('past_due')->and($ledger->advanceAll())->toBe(0);

    $this->travel(15)->days();
    expect($ledger->advanceAll())->toBe(2)->and($of($this->sunrise())->status)->toBe('expired')
        ->and(SubscriptionEvent::acrossSchools()->where('school_id', $this->sunrise()->id)->orderBy('id')->pluck('event')->all())
        ->toBe(['created', 'past_due', 'expired']);
});

it('keeps an expired school readable but not writable, even if the scheduler never ran', function () {
    $members = DB::table('school_memberships')->count();
    $this->travel(60)->days();

    $this->api('GET', 'school/profile', as: 'owner@sunrise.test')->assertOk();
    $this->api('PUT', 'school/profile', ['city' => 'X'], as: 'owner@sunrise.test')->assertForbidden()->assertJsonPath('code', 'subscription-read-only');
    $this->api('POST', 'support-tickets', ['subject' => 'Renew', 'body' => 'How do we renew?'], as: 'owner@sunrise.test')->assertCreated();
    $this->api('GET', 'auth/me', as: 'owner@sunrise.test')->assertJsonPath('data.active_school.writable', false);
    expect(DB::table('school_memberships')->count())->toBe($members);
});

it('stays writable during the grace period', function () {
    $this->travel(35)->days();
    $this->api('PUT', 'school/profile', ['city' => 'Jaunpur'], as: 'owner@sunrise.test')->assertOk();
});

it('becomes writable again when the platform renews it', function () {
    $this->travel(60)->days();
    app(SubscriptionLedger::class)->advanceAll();
    $this->api('PUT', "platform/schools/{$this->sunrise()->id}/subscription",
        ['status' => 'active', 'current_period_end' => now()->addYear()->toDateString()], token: $this->platformToken())
        ->assertOk()->assertJsonPath('data.status', 'active');
    $this->api('PUT', 'school/profile', ['city' => 'Jaunpur'], as: 'owner@sunrise.test')->assertOk();
});

it('blocks modules outside the plan and names the plan that has them', function () {
    $this->api('POST', 'branches', ['name' => 'North', 'code' => 'NORTH'], as: 'owner@greenvalley.test')
        ->assertForbidden()->assertJsonPath('code', 'feature-not-enabled')->assertJsonPath('detail', 'This feature is available in the Enterprise plan.');
    $this->api('POST', 'branches', ['name' => 'North', 'code' => 'NORTH'], as: 'owner@sunrise.test')->assertCreated();
});

it('enforces the branch limit', function () use ($of) {
    $of($this->sunrise())->plan->update(['limits' => ['branches' => 2]]);
    $this->api('POST', 'branches', ['name' => 'North', 'code' => 'NORTH'], as: 'owner@sunrise.test')->assertCreated();
    $this->api('POST', 'branches', ['name' => 'South', 'code' => 'SOUTH'], as: 'owner@sunrise.test')->assertForbidden()->assertJsonPath('code', 'plan-limit-exceeded');
});
