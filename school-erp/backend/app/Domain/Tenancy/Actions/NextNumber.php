<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\NumberSequence;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Hands out numbers such as 2026-0042, one at a time per school. The row lock is held until the
 * caller's transaction ends, so a number is never given twice and a rolled-back one is reused.
 */
final class NextNumber
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @param Closure(string): bool $taken numbers typed in by hand are skipped */
    public function __invoke(string $scope, string $period, string $prefix, Closure $taken): string
    {
        return DB::transaction(function () use ($scope, $period, $prefix, $taken): string {
            $key = ['school_id' => $this->tenant->idOrFail(), 'scope' => $scope, 'period_key' => $period];
            NumberSequence::query()->insertOrIgnore($key + ['last_value' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $sequence = NumberSequence::query()->where('scope', $scope)->where('period_key', $period)->lockForUpdate()->firstOrFail();

            do {
                $sequence->last_value++;
                $number = sprintf('%s%s-%04d', $prefix, $period, $sequence->last_value);
            } while ($taken($number));

            $sequence->save();

            return $number;
        });
    }
}
