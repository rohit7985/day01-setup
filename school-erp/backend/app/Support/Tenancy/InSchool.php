<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Models\School;
use Closure;

/**
 * Job middleware: rebuilds tenant context from the job's own school_id. Records are
 * then loaded through SchoolScope, so a tampered id finds nothing (TESTING_STRATEGY §3).
 */
final class InSchool
{
    public function __construct(private readonly int $schoolId) {}

    public function handle(object $job, Closure $next): mixed
    {
        School::query()->findOrFail($this->schoolId);

        return app(TenantContext::class)->runFor($this->schoolId, static fn (): mixed => $next($job));
    }
}
