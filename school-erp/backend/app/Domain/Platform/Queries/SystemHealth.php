<?php

declare(strict_types=1);

namespace App\Domain\Platform\Queries;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Live dependency checks (DEPLOYMENT_GUIDE §8). */
final class SystemHealth
{
    public const HEARTBEAT = 'health:scheduler-heartbeat';

    public function databaseUp(): bool
    {
        return $this->check(static fn () => DB::select('select 1'))['ok'];
    }

    /** @return array{ok: bool, checks: array<string, array{ok: bool, latency_ms: float, detail: string|null}>} */
    public function __invoke(): array
    {
        $checks = [
            'database' => $this->check(static fn () => DB::select('select 1') ? null : 'no answer'),
            'cache' => $this->check(static function (): void {
                $value = Str::random(8);
                Cache::put('health:probe', $value, 10);
                throw_unless(Cache::get('health:probe') === $value, 'cache did not return the stored value');
            }),
            'storage' => $this->check(static function (): void {
                $path = 'health/'.Str::uuid();
                Storage::put($path, 'ok');
                throw_unless(Storage::get($path) === 'ok', 'storage did not return the stored file');
                Storage::delete($path);
            }),
            'queue' => $this->check(static function (): string {
                $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
                throw_if($failed > 10, $failed.' failed jobs in 24 h');

                return Queue::size().' waiting, '.$failed.' failed in 24 h';
            }),
            'scheduler' => $this->check(static function (): string {
                $last = Cache::get(self::HEARTBEAT);
                throw_if($last === null || now()->timestamp - (int) $last > 180, 'no heartbeat in the last 3 minutes');

                return 'running';
            }),
        ];

        return ['ok' => collect($checks)->every(static fn (array $check): bool => $check['ok']), 'checks' => $checks];
    }

    /** @return array{ok: bool, latency_ms: float, detail: string|null} */
    private function check(Closure $probe): array
    {
        $start = hrtime(true);

        try {
            $detail = $probe();
            $ok = true;
        } catch (Throwable $e) {
            report($e);
            $ok = false;
            // Driver errors can name hosts and users; only our own messages are safe to show.
            $detail = $e::class === \RuntimeException::class ? $e->getMessage() : 'unavailable';
        }

        return ['ok' => $ok, 'latency_ms' => round((hrtime(true) - $start) / 1e6, 1), 'detail' => is_string($detail) ? $detail : null];
    }
}
