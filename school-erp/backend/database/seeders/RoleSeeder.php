<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Actions\ProvisionRoles;
use Illuminate\Database\Seeder;

/** Permission catalogue and platform role. Schools get their 16 roles when they are created. */
class RoleSeeder extends Seeder
{
    public function run(ProvisionRoles $roles): void
    {
        $roles->catalogue();
    }
}
