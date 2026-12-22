<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * Smoke test proving the Pest suite runs against real MySQL 8.4
 * (school_erp_test), not SQLite in-memory — per TESTING_STRATEGY §3.
 * This is infrastructure, not a business requirement.
 */
test('the test database is MySQL and migrations are applied', function () {
    expect(DB::connection()->getDriverName())->toBe('mysql')
        // Parallel runs append _test_N.
        ->and(DB::connection()->getDatabaseName())->toStartWith('school_erp_test')
        ->and(DB::getSchemaBuilder()->hasTable('users'))->toBeTrue()
        ->and(DB::getSchemaBuilder()->hasTable('migrations'))->toBeTrue();
});

test('refreshdatabase rolls back to the seeded state', function () {
    expect(DB::table('users')->where('email', 'smoke@example.test')->exists())->toBeFalse();

    DB::table('users')->insert([
        'name' => 'Smoke',
        'email' => 'smoke@example.test',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DB::table('users')->where('email', 'smoke@example.test')->count())->toBe(1);
});
