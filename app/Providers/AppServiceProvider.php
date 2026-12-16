<?php

namespace App\Providers;

use App\Domain\Admin\ApplyConfiguredMailSender;
use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\StripeConfig;
use App\Domain\Identity\Listeners\LinkPendingGoogleAccount;
use App\Domain\Identity\Listeners\RecordLoginEvents;
use App\Domain\Identity\Listeners\TrackSuperAdminTwoFactor;
use App\Domain\Support\AlertNotifier;
use App\Domain\Support\ErrorReporter;
use App\Domain\Support\Events\CriticalErrorRecorded;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Events\MessageSending;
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
        // One instance: it must notice what is logged while it records something itself.
        $this->app->singleton(ErrorReporter::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        StripeConfig::assertValid();
        $this->configureDefaults();
        $this->configureDevCommands();

        // HLD Part E: contact form 3 per 10 minutes per IP.
        RateLimiter::for('contact', fn ($request) => Limit::perMinutes(10, 3)->by((string) $request->ip()));

        // Phase 5 starting values; the HLD sets only the verification resend (1/min) limit (D-044).
        RateLimiter::for('email-change', fn ($request) => Limit::perHour(5)->by((string) $request->user()?->getAuthIdentifier()));
        RateLimiter::for('email-change-resend', fn ($request) => [
            Limit::perMinute(1)->by((string) $request->user()?->getAuthIdentifier()),
            Limit::perHour(6)->by((string) $request->user()?->getAuthIdentifier()),
        ]);
        RateLimiter::for('email-change-confirm', fn ($request) => Limit::perMinute(10)->by((string) $request->ip()));
        // HLD C5: POST /generations only, per user; status checks have their own limiter (D-026).
        RateLimiter::for('generate', fn ($request) => Limit::perMinute((int) config('generation.rate_limits.generate'))
            ->by((string) $request->user()?->getAuthIdentifier())
            ->response(fn ($request, array $headers) => response()->json([
                'code' => 'rate_limited',
                'message' => 'Too many generation requests. Please wait a minute and try again.',
            ], 429, $headers)));
        // Status checks, stream opens, cancel and acknowledge: one shared per-user limit (HLD C6.5).
        RateLimiter::for('generation-tracking', fn ($request) => Limit::perMinute((int) config('generation.rate_limits.tracking'))
            ->by((string) $request->user()?->getAuthIdentifier()));
        // Stream opens: a tighter per-user limit, since each open stream holds a PHP process (D-048).
        RateLimiter::for('generation-stream', fn ($request) => Limit::perMinute((int) config('generation.rate_limits.stream'))
            ->by((string) $request->user()?->getAuthIdentifier())
            ->response(fn ($request, array $headers) => response()->json([
                'code' => 'rate_limited',
                'message' => 'Too many connection attempts. Please wait a moment.',
            ], 429, $headers)));
        RateLimiter::for('content-save', fn ($request) => Limit::perMinute((int) config('content.saves_per_minute'))
            ->by((string) $request->user()?->getAuthIdentifier()));
        RateLimiter::for('checkout', fn ($request) => Limit::perMinute((int) config('billing.checkouts_per_minute'))
            ->by((string) $request->user()?->getAuthIdentifier())
            ->response(fn ($request, array $headers) => response()->json([
                'code' => 'rate_limited',
                'message' => 'Too many purchase attempts. Please wait a minute and try again.',
            ], 429, $headers)));
        // Settings → Two-Factor code checks and switch-off (HLD A5: 5 attempts per minute, as the challenge).
        RateLimiter::for('two-factor-manage', fn ($request) => Limit::perMinute(5)->by('two-factor-manage:'.$request->user()?->getAuthIdentifier()));
        RateLimiter::for('password-setup', fn ($request) => Limit::perHour(3)->by((string) $request->user()?->getAuthIdentifier()));
    }

    /**
     * `composer run dev`: a live stream holds one server process, so several are needed; the
     * worker also takes the generations queue; the scheduler runs the watchdog.
     */
    private function configureDevCommands(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            DevCommands::register('env PHP_CLI_SERVER_WORKERS=4 php artisan serve --no-reload', 'server');
        }

        DevCommands::artisan('queue:listen --queue=generations,default --tries=1 --timeout=0 --sleep=1', 'queue');
        DevCommands::artisan('schedule:work', 'scheduler');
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
        // The sender from Settings → Email (D-037).
        Event::listen(MessageSending::class, ApplyConfiguredMailSender::class);
        // Warning+ goes to error_logs; critical records email the admins (HLD C7.5).
        Event::listen(MessageLogged::class, ErrorReporter::class);
        Event::listen(CriticalErrorRecorded::class, AlertNotifier::class);
    }
}
