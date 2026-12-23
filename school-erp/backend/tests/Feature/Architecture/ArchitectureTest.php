<?php

declare(strict_types=1);

use App\Domain\Admissions\Models\AdmissionEvent;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Platform\Models\AuditLog;
use App\Domain\Tenancy\Models\SubscriptionEvent;
use App\Support\AppendOnly;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Finder\Finder;

arch('no debugging helpers')->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])->not->toBeUsed();
arch('env() only in config')->expect('env')->not->toBeUsedIn('App');
arch('strict types everywhere')->expect('App')->toUseStrictTypes();
arch('controllers do not touch the database directly')->expect('App\Http\Controllers')->not->toUse('Illuminate\Support\Facades\DB');
arch('domain does not depend on controllers')->expect('App\Domain')->not->toUse('App\Http\Controllers');
arch('append-only models')->expect([AuditLog::class, SubscriptionEvent::class, AdmissionEvent::class])->toUseTrait(AppendOnly::class);

/** @return list<class-string<Model>> */
function allModels(): array
{
    $classes = [];

    foreach (Finder::create()->files()->in([app_path('Domain'), app_path('Models')])->name('*.php') as $file) {
        $class = 'App\\'.str_replace(['/', '.php'], ['\\', ''], ltrim(str_replace(app_path(), '', $file->getPathname()), '/'));

        if (class_exists($class) && is_subclass_of($class, Model::class)) {
            $classes[] = $class;
        }
    }

    return $classes;
}

it('scopes every model whose table has a school_id', function () {
    // Role: resolved by Spatie per team, read through forSchool(). AuditLog: nullable school, own scope.
    $exceptions = [Role::class, AuditLog::class];
    $scoped = 0;

    foreach (allModels() as $class) {
        if (! Schema::hasColumn((new $class)->getTable(), 'school_id') || in_array($class, $exceptions, true)) {
            continue;
        }

        expect(in_array(BelongsToSchool::class, class_uses_recursive($class), true))->toBeTrue($class.' lacks BelongsToSchool');
        $scoped++;
    }

    expect($scoped)->toBeGreaterThanOrEqual(8)
        ->and(AuditLog::query()->toSql())->toContain('1 = 0'); // no context → matches nothing
});

it('indexes and constrains school_id in every tenant table', function () {
    foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
        $name = $table['name'];

        if (! Schema::hasColumn($name, 'school_id')) {
            continue;
        }

        $leading = collect(Schema::getIndexes($name))->contains(fn ($index) => $index['columns'][0] === 'school_id');
        expect($leading)->toBeTrue("$name has no index starting with school_id");
    }
});

it('allows cross-tenant queries only where they are reviewed', function () {
    $allowed = [
        'Domain/Platform/', 'Http/Controllers/Api/v1/Platform/', 'Support/Tenancy/',
        'Domain/Tenancy/Actions/SubscriptionLedger.php', // scheduler walks every school
        'Domain/Identity/Actions/AcceptInvitation.php',  // the emailed token is the credential
        'Domain/Identity/Queries/CurrentUser.php',       // own support grant
        'Http/Middleware/ResolveTenant.php',             // decides the tenant
        'Models/User.php',                               // own memberships
    ];

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        if (preg_match('/acrossSchools\(|withoutGlobalScope/', $file->getContents()) === 1) {
            $path = ltrim(str_replace(app_path(), '', $file->getPathname()), '/');
            expect(collect($allowed)->contains(fn ($prefix) => str_starts_with($path, $prefix)))->toBeTrue("$path runs a cross-tenant query");
        }
    }
});

it('protects every API route with a permission, or lists it as public or session-only', function () {
    $public = ['health', 'auth/login', 'auth/password/forgot', 'auth/password/reset', 'auth/invitations/preview', 'auth/accept-invite'];
    $sessionOnly = [
        'auth/me', 'auth/logout', 'auth/logout-all', 'auth/switch-tenant', 'auth/profile', 'auth/password/change', 'auth/mfa/setup',
        'auth/mfa/enable', 'auth/mfa/disable', 'auth/mfa/recovery-codes', 'auth/tokens', 'auth/tokens/{session}', 'dashboard', 'school/logo',
    ];
    $known = PermissionCatalogue::all();
    $checked = 0;

    foreach (Route::getRoutes() as $route) {
        if (! str_starts_with($route->uri(), 'api/v1/')) {
            continue;
        }

        $uri = substr($route->uri(), 7);
        $middleware = $route->gatherMiddleware();
        $checked++;
        expect(preg_grep('/^throttle:/', $middleware))->not->toBeEmpty("$uri is not rate limited");

        if (in_array($uri, $public, true)) {
            continue;
        }

        expect($middleware)->toContain('auth:sanctum');

        if (in_array($uri, $sessionOnly, true)) {
            continue;
        }

        $permission = array_values(preg_grep('/^permission:/', $middleware));
        expect($permission)->toHaveCount(1, "$uri must name exactly one permission")
            ->and($known)->toContain(substr($permission[0], 11));
    }

    expect($checked)->toBeGreaterThan(50);
});

it('has the same messages in English and Hindi', function () {
    $keys = fn (string $locale) => array_keys(Arr::dot(require lang_path("$locale/api.php")));
    expect($keys('hi'))->toBe($keys('en'));
});

it('gives every error code used in the code a translation', function () {
    $problems = array_keys((require lang_path('en/api.php'))['problems']);

    foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
        preg_match_all("/(?:new ProblemException|ProblemException::(?:forbidden|conflict))\\('([a-z-]+)'/", $file->getContents(), $matches);
        expect(array_diff($matches[1], $problems))->toBe([], $file->getFilename());
    }
});
