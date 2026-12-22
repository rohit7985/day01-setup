<?php

declare(strict_types=1);

use App\Http\Middleware;
use App\Support\Http\ProblemException;
use App\Support\Http\ProblemRenderer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware as MiddlewareConfig;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (MiddlewareConfig $middleware): void {
        $middleware->prepend(Middleware\AssignCorrelationId::class);
        $middleware->append([Middleware\SecurityHeaders::class, Middleware\SetLocale::class]);
        $middleware->trustProxies(at: explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1')));
        $middleware->redirectGuestsTo(static fn () => null);

        $middleware->alias([
            'account' => Middleware\EnsureAccountReady::class,
            'tenant.resolve' => Middleware\ResolveTenant::class,
            'subscription.writable' => Middleware\EnsureSubscriptionWritable::class,
            'permission' => Middleware\EnsurePermission::class,
            'feature' => Middleware\EnsureFeature::class,
            'platform' => Middleware\EnsurePlatformAdmin::class,
        ]);

        // Identity, tenant and permission are settled before route-model binding: a binding
        // without tenant context finds nothing, and a denied user learns nothing from a 404.
        foreach ([
            Middleware\EnsureAccountReady::class,
            Middleware\EnsurePlatformAdmin::class,
            Middleware\ResolveTenant::class,
            Middleware\EnsurePermission::class,
        ] as $class) {
            $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: $class);
        }
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            static fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->dontReport(ProblemException::class);
        $exceptions->render(static fn (Throwable $e, Request $request) => (new ProblemRenderer)($e, $request));
    })->create();
