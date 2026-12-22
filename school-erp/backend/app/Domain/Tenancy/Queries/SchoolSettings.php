<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Queries;

use App\Domain\Tenancy\Models\SchoolSetting;
use App\Domain\Tenancy\Support\SettingsCatalogue;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;

/** Effective settings of the active school: stored values over defaults, cached per school. */
final class SchoolSettings
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        return Cache::remember(
            $this->tenant->cacheKey('settings'),
            now()->addHour(),
            static fn (): array => array_merge(
                SettingsCatalogue::defaults(),
                SchoolSetting::query()->get()
                    ->whereIn('key', array_keys(SettingsCatalogue::DEFINITIONS))
                    ->mapWithKeys(static fn (SchoolSetting $s): array => [$s->key => $s->value])->all(),
            ),
        );
    }

    public function forget(): void
    {
        Cache::forget($this->tenant->cacheKey('settings'));
    }
}
