<?php

namespace App\Providers;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Identity\Listeners\LinkPendingGoogleAccount;
use App\Domain\Identity\Listeners\RecordLoginEvents;
use App\Domain\Identity\Listeners\TrackSuperAdminTwoFactor;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Per request and per queued job, so a long-running worker never keeps old settings.
        $this->app->scoped(SettingsRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        // HLD Part E: contact form 3 per 10 minutes per IP.
        RateLimiter::for('contact', fn ($request) => Limit::perMinutes(10, 3)->by((string) $request->ip()));

        // Phase 5 starting values; the HLD sets only the verification resend (1/min) limit (D-044).
        RateLimiter::for('email-change', fn ($request) => Limit::perHour(5)->by((string) $request->user()?->getAuthIdentifier()));
        RateLimiter::for('email-change-resend', fn ($request) => [
            Limit::perMinute(1)->by((string) $request->user()?->getAuthIdentifier()),
            Limit::perHour(6)->by((string) $request->user()?->getAuthIdentifier()),
        ]);
        RateLimiter::for('email-change-confirm', fn ($request) => Limit::perMinute(10)->by((string) $request->ip()));
        RateLimiter::for('password-setup', fn ($request) => Limit::perHour(3)->by((string) $request->user()?->getAuthIdentifier()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Outside production a lazy load throws, so N+1 queries fail in tests (D-038).
        Model::preventLazyLoading(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        // HLD A5: at least 8 characters, and in production not a known breached password.
        Password::defaults(fn (): Password => app()->isProduction()
            ? Password::min(8)->uncompromised()
            : Password::min(8),
        );

        Event::subscribe(RecordLoginEvents::class);
        Event::subscribe(TrackSuperAdminTwoFactor::class);
        Event::listen(Login::class, LinkPendingGoogleAccount::class);
    }
}
