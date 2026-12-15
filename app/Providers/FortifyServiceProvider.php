<?php

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use App\Actions\Fortify\ResetUserPassword;
use App\Domain\Identity\AuthNotice;
use App\Domain\Identity\LoginMethod;
use App\Domain\Identity\PendingGoogleLink;
use App\Http\Controllers\Auth\VerifyEmailController;
use App\Http\Responses\LoginResponse;
use App\Http\Responses\PasswordResetLinkResponse;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse as TwoFactorLoginResponseContract;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\Http\Controllers\VerifyEmailController as FortifyVerifyEmailController;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponseContract::class, LoginResponse::class);
        $this->app->bind(FortifyVerifyEmailController::class, VerifyEmailController::class);
        $this->app->singleton(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // The emailed reset link opens the reset mode of /auth directly (HLD A3 P2b).
        ResetPassword::createUrlUsing(fn (User $user, string $token): string => url('/auth?'.http_build_query([
            'mode' => 'reset',
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ])));

        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
    }

    /**
     * Configure Fortify actions.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
        Fortify::createUsersUsing(CreateNewUser::class);

        // The password is checked first, so the suspension message never shows for a wrong password
        // (HLD B1.1). A superadmin never gets a remember-me cookie (HLD A5, F-07).
        Fortify::authenticateUsing(function (Request $request): ?User {
            $user = User::query()->where('email', Str::lower(trim((string) $request->input(Fortify::username()))))->first();

            if (! $user || $user->password === null || ! Hash::check((string) $request->input('password'), $user->password)) {
                return null;
            }

            if ($user->isSuspended()) {
                AuthNotice::flashSuspended($request->session(), $user);

                throw ValidationException::withMessages([Fortify::username() => $user->suspensionMessage()]);
            }

            // A password login is never a Google login, and it proves ownership for a waiting Google link (HLD B1.2).
            $request->session()->forget(LoginMethod::SESSION_KEY);
            PendingGoogleLink::markPasswordProven($request->session(), $user);

            if ($user->isSuperAdmin()) {
                $request->merge(['remember' => false]);
            }

            return $user;
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        // Login, register, forgot, reset and the 2FA challenge are modes of the one /auth page
        // (HLD A5). Fortify's own GET pages forward there, keeping flashed errors for one more request.
        Fortify::loginView(fn (Request $request) => $this->toAuthPage($request, ['mode' => 'login']));

        Fortify::registerView(fn (Request $request) => $this->toAuthPage($request, ['mode' => 'register']));

        Fortify::requestPasswordResetLinkView(fn (Request $request) => $this->toAuthPage($request, ['mode' => 'forgot']));

        Fortify::resetPasswordView(fn (Request $request) => $this->toAuthPage($request, [
            'mode' => 'reset',
            'token' => (string) $request->route('token'),
            'email' => (string) $request->query('email', ''),
        ]));

        Fortify::twoFactorChallengeView(fn (Request $request) => $this->toAuthPage($request, ['mode' => 'two-factor']));

        Fortify::verifyEmailView(fn (Request $request) => Inertia::render('auth/VerifyEmail', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/ConfirmPassword'));
    }

    /**
     * @param  array<string, string>  $query
     */
    private function toAuthPage(Request $request, array $query): RedirectResponse
    {
        $request->session()->reflash();

        return redirect('/auth?'.http_build_query($query));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('two-factor', function (Request $request) {
            return Limit::perMinute(5)->by($request->session()->get('login.id'));
        });

        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        // HLD C7.4 limits for routes Fortify leaves open; applied by ThrottleAuthRoutes.
        RateLimiter::for('register', fn (Request $request) => Limit::perHour(3)->by((string) $request->ip()));

        RateLimiter::for('forgot-password', fn (Request $request) => Limit::perHour(3)->by(
            Str::lower(trim((string) $request->input(Fortify::email()))),
        ));

        // Google callback: not in the HLD limits; a technical guard against callback flooding.
        RateLimiter::for('google', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));

        RateLimiter::for('verification-resend', fn (Request $request) => [
            Limit::perMinute(1)->by((string) $request->user()?->getAuthIdentifier()),
            Limit::perHour(6)->by((string) $request->user()?->getAuthIdentifier()),
        ]);
    }
}
