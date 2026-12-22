<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\SchoolBranch;
use App\Domain\Tenancy\Support\SubscriptionAccess;
use App\Support\Audit\AuditLogger;
use App\Support\Http\ProblemException;
use Illuminate\Support\Facades\DB;

final class SaveBranch
{
    public function __construct(private readonly SubscriptionAccess $access, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function create(array $data): SchoolBranch
    {
        return DB::transaction(function () use ($data): SchoolBranch {
            // Lock the school's branches so two requests cannot both squeeze under the limit.
            $this->access->assertBelowLimit('branches', SchoolBranch::query()->lockForUpdate()->count());

            $branch = SchoolBranch::query()->create($data + ['is_primary' => false, 'status' => 'active']);
            $this->audit->record('branch.created', $branch, after: $data);

            return $branch;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(SchoolBranch $branch, array $data): SchoolBranch
    {
        if ($branch->is_primary && ($data['status'] ?? 'active') !== 'active') {
            throw ProblemException::conflict('primary-branch');
        }

        $branch->fill($data);
        $this->audit->saveWithAudit($branch, 'branch.updated');

        return $branch;
    }
}
