<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Platform\Models\SupportAccessGrant;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * The active school for one request, job or command. Set only from server-side
 * facts (membership, support grant, job payload re-checked against the database).
 */
final class TenantContext
{
    /** Spatie's pivot needs a non-null team, so platform assignments use team 0. */
    public const PLATFORM_TEAM = 0;

    private ?int $schoolId = null;

    private ?SupportAccessGrant $supportGrant = null;

    public function __construct(private readonly PermissionRegistrar $registrar) {}

    public function set(int $schoolId, ?SupportAccessGrant $supportGrant = null): void
    {
        $this->schoolId = $schoolId;
        $this->supportGrant = $supportGrant;
        $this->registrar->setPermissionsTeamId($schoolId);
    }

    public function clear(): void
    {
        $this->schoolId = null;
        $this->supportGrant = null;
        $this->registrar->setPermissionsTeamId(null);
    }

    /**
     * Run a callback inside a school, restoring whatever was active before.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runFor(int $schoolId, callable $callback): mixed
    {
        [$previousId, $previousGrant] = [$this->schoolId, $this->supportGrant];
        $previousTeam = $this->registrar->getPermissionsTeamId();
        $this->set($schoolId);

        try {
            return $callback();
        } finally {
            $this->schoolId = $previousId;
            $this->supportGrant = $previousGrant;
            $this->registrar->setPermissionsTeamId($previousTeam);
        }
    }

    public function id(): ?int
    {
        return $this->schoolId;
    }

    public function has(): bool
    {
        return $this->schoolId !== null;
    }

    public function idOrFail(): int
    {
        return $this->schoolId ?? throw new RuntimeException('Tenant context is not set (ADR-002).');
    }

    public function supportGrant(): ?SupportAccessGrant
    {
        return $this->supportGrant;
    }

    public function cacheKey(string $key): string
    {
        return sprintf('school:%d:%s', $this->idOrFail(), $key);
    }

    public function storagePath(string $path): string
    {
        return sprintf('schools/%d/%s', $this->idOrFail(), ltrim($path, '/'));
    }
}
