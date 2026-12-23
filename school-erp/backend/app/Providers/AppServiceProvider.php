<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Models\PersonalAccessToken;
use App\Domain\Identity\Support\Tokens;
use App\Support\Tenancy\TenantContext;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * `scoped` = one instance per request or job, so one school's context can
     * never leak into the next (Octane-safe, worker-safe).
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Lazy loading and silently dropped attributes are bugs; fail on them outside production.
        Model::shouldBeStrict(! $this->app->isProduction());

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);
        Sanctum::getAccessTokenFromRequestUsing(Tokens::fromRequest(...));

        RateLimiter::for('api', static fn (Request $request): Limit => $request->isMethodSafe()
            ? Limit::perMinute(300)->by('read:'.($request->user()?->getAuthIdentifier() ?? $request->ip()))
            : Limit::perMinute(120)->by('write:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('public-auth', static fn (Request $request): Limit => Limit::perMinute(config('erp.auth_requests_per_minute'))->by('auth:'.$request->ip()));

        // Emails cost money and can be used to harass, so limit them per address too.
        RateLimiter::for('password-email', static fn (Request $request): array => [
            Limit::perMinute(5)->by('forgot-ip:'.$request->ip()),
            Limit::perMinutes(15, 3)->by('forgot:'.sha1(mb_strtolower($request->string('email')->toString()))),
        ]);

        Scramble::configure()->withDocumentTransformers(static function (OpenApi $openApi): void {
            $openApi->secure(SecurityScheme::http('bearer'));
        });
    }
}
