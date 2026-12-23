<?php

declare(strict_types=1);

use App\Domain\Platform\Queries\SystemHealth;
use App\Domain\Students\Actions\ImportStudents;
use App\Domain\Students\Models\StudentImport;
use App\Domain\Tenancy\Actions\SubscriptionLedger;
use App\Domain\Tenancy\Models\School;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('subscriptions:advance', function (SubscriptionLedger $ledger): void {
    $this->info($ledger->advanceAll().' subscription(s) changed status.');
})->purpose('Persist trial, grace and expiry transitions. Deletes nothing.');

Artisan::command('students:discard-imports', function (TenantContext $tenant, ImportStudents $imports): void {
    foreach (School::query()->pluck('id') as $schoolId) {
        $tenant->runFor($schoolId, static fn () => StudentImport::query()->whereNotNull('file_path')->where('status', 'previewed')
            ->where('created_at', '<', now()->subDay())->get()->each($imports->discard(...)));
    }
})->purpose('Delete uploaded student lists that nobody confirmed within a day.');

Schedule::call(static fn () => Cache::put(SystemHealth::HEARTBEAT, now()->timestamp, 600))
    ->everyMinute()->name('scheduler-heartbeat');
Schedule::command('subscriptions:advance')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('students:discard-imports')->hourly()->onOneServer()->withoutOverlapping();
Schedule::command('sanctum:prune-expired --hours=24')->daily()->onOneServer();
Schedule::command('auth:clear-resets')->daily()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes()->when(static fn (): bool => config('queue.default') === 'redis');
