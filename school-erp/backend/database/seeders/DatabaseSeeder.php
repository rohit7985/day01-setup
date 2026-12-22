<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Reference data, safe in every environment.
        $this->call([RoleSeeder::class, PlanSeeder::class]);

        // Fictional schools with known passwords: never in production.
        if (app()->environment('local', 'testing')) {
            $this->call(DemoSchoolsSeeder::class);
        }
    }
}
