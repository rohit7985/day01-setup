<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Queries;

use App\Domain\Academics\Models\SchoolClass;
use App\Domain\Identity\Models\SchoolMembership;
use App\Domain\Identity\Models\UserInvitation;
use App\Domain\Tenancy\Models\School;
use App\Domain\Tenancy\Models\SchoolSetting;
use App\Support\Tenancy\TenantContext;

/** Setup checklist, derived from real data so it can always be resumed (W1.4). Later phases add steps. */
final class SetupProgress
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return array{steps: list<array{key: string, done: bool, required: bool}>, ready: bool, completed: bool} */
    public function __invoke(): array
    {
        $school = School::query()->findOrFail($this->tenant->idOrFail());
        $profileDone = collect(['board', 'address_line1', 'city', 'state', 'pin_code', 'contact_phone'])
            ->every(static fn (string $field): bool => filled($school->getAttribute($field)));

        $steps = [
            ['key' => 'profile', 'done' => $profileDone, 'required' => true],
            ['key' => 'settings', 'done' => SchoolSetting::query()->where('key', 'working_days')->exists(), 'required' => true],
            ['key' => 'logo', 'done' => $school->logo_path !== null, 'required' => false],
            [
                'key' => 'team',
                'done' => SchoolMembership::query()->count() > 1 || UserInvitation::query()->where('invited_by', '!=', $school->created_by)->exists(),
                'required' => false,
            ],
            ['key' => 'academics', 'done' => SchoolClass::query()->exists(), 'required' => false],
        ];

        return [
            'steps' => $steps,
            'ready' => collect($steps)->every(static fn (array $step): bool => $step['done'] || ! $step['required']),
            'completed' => $school->status !== School::STATUS_ONBOARDING,
        ];
    }
}
