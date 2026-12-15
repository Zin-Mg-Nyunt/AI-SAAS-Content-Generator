<?php

namespace App\Http\Middleware;

use App\Domain\Admin\PublicSiteSettings;
use App\Domain\Admin\SettingsRepository;
use App\Domain\Billing\Models\Wallet;
use App\Domain\Billing\StripeConfig;
use App\Domain\Generation\GenerationPageData;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            // The website name and logo from Settings → General (HLD A7).
            'name' => fn (): string => app(PublicSiteSettings::class)->toArray()['site_name'],
            'logoUrl' => fn (): ?string => app(PublicSiteSettings::class)->toArray()['logo_url'],
            'auth' => [
                'user' => $user,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            // The "Demo payments" note (HLD B3.2); false in Live Mode.
            'stripeTestMode' => ! StripeConfig::livemode(),
            'maintenance' => function (): array {
                $maintenance = app(SettingsRepository::class)->group('maintenance');

                return [
                    'enabled' => filter_var($maintenance['enabled'], FILTER_VALIDATE_BOOL),
                    'message' => (string) $maintenance['message'],
                ];
            },
            // Signed-in users only: available credits and their generations (HLD A6 shell, C6.3).
            ...($user === null ? [] : [
                'credits' => fn (): array => ['available' => (int) Wallet::query()->find($user->id)?->available()],
                'generationTracking' => fn (): array => app(GenerationPageData::class)->tracking($user),
            ]),
        ];
    }
}
