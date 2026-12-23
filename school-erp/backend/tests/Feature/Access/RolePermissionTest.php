<?php

declare(strict_types=1);

use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\RoleCatalogue;
use Spatie\Permission\PermissionRegistrar;

$codes = fn ($test, string $email): array => $test->api('GET', 'auth/me', as: $email)->json('data.active_school.permissions');

it('seeds 16 roles per school plus one platform role', function () {
    expect(Role::forSchool($this->sunrise()->id)->count())->toBe(16)
        ->and(Role::query()->whereNull('school_id')->pluck('name')->all())->toBe(['platform_super_admin']);
});

it('uses only known permissions, and never platform ones, in school roles', function () {
    foreach (array_keys(RoleCatalogue::SCHOOL_ROLES) as $slug) {
        $permissions = RoleCatalogue::permissionsFor($slug);
        expect(array_diff($permissions, PermissionCatalogue::school()))->toBe([])->and($permissions)->not->toBeEmpty();
    }
});

it('gives HR no exam or fee powers (R-EXM, R-CONF)', function () use ($codes) {
    expect(preg_grep('/^(marks|result|report_card|exam|fee|cashbook|ledger|expense|finance)/', $codes($this, 'hr@sunrise.test')))->toBe([]);
});

it('gives the accountant no salary structures, payslips or confidential HR data (R-CONF)', function () use ($codes) {
    $held = $codes($this, 'accounts@sunrise.test');
    expect(preg_grep('/^(payslip|appraisal)/', $held))->toBe([])
        ->and($held)->toContain('payroll.payment_export')->not->toContain('payroll.view')->not->toContain('employee.confidential.view');
});

it('gives parents only child-scoped or personal permissions', function () use ($codes) {
    expect(preg_grep('/\.(child|self)$/', $codes($this, 'parent@sunrise.test'), PREG_GREP_INVERT))->toBe([]);
});

it('denies a parent on every permission-protected tenant route', function () {
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        $middleware = $route->gatherMiddleware();

        if (! in_array('tenant.resolve', $middleware, true) || preg_grep('/^permission:/', $middleware) === []) {
            continue;
        }

        $uri = preg_replace('/\{\w+\}/', '1', str_replace('api/v1/', '', $route->uri()));
        $this->api($route->methods()[0], $uri, as: 'parent@sunrise.test')->assertForbidden();
        $checked++;
    }

    expect($checked)->toBeGreaterThan(20);
});

it('denies school users, owners included, on every platform route', function () {
    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/platform/')) {
            continue;
        }

        $uri = preg_replace('/\{\w+\}/', '1', str_replace('api/v1/', '', $route->uri()));
        $this->api($route->methods()[0], $uri, as: 'owner@sunrise.test')->assertForbidden();
        $this->api($route->methods()[0], $uri)->assertStatus(401);
    }
});

it('never answers a permission check from a stale shared cache', function () {
    // Fill Spatie's day-long cache, then change the rows underneath it, as a request that raced a commit would leave things.
    app(PermissionRegistrar::class)->getPermissions();
    $accountant = $this->role($this->sunrise(), 'accountant');
    $viewer = DB::table('permissions')->where('name', 'member.view')->value('id');
    $this->api('GET', 'members', as: 'accounts@sunrise.test')->assertForbidden();

    DB::table('role_has_permissions')->insert(['role_id' => $accountant->id, 'permission_id' => $viewer]);
    $this->api('GET', 'members', as: 'accounts@sunrise.test')->assertOk();
    DB::table('role_has_permissions')->where(['role_id' => $accountant->id, 'permission_id' => $viewer])->delete();
    $this->api('GET', 'members', as: 'accounts@sunrise.test')->assertForbidden();
});
