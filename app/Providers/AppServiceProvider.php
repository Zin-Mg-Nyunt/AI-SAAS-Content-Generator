<?php

namespace App\Providers;

use App\Domain\Admin\SettingsRepository;
use App\Domain\Identity\Listeners\LinkPendingGoogleAccount;
use App\Domain\Identity\Listeners\RecordLoginEvents;
use App\Domain\Identity\Listeners\TrackSuperAdminTwoFactor;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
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
