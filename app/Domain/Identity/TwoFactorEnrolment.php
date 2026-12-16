<?php

namespace App\Domain\Identity;

use App\Models\User;
use BaconQrCode\Renderer\Color\Rgb;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\Fill;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Session\Session;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

/**
 * A superadmin's half-finished 2FA enrolment (D-040): turning 2FA on, or moving it to a new
 * device. The new secret waits in the session, encrypted with the app key, and reaches the
 * account only when a code from the new device is confirmed. Until then the account keeps
 * exactly the 2FA state it had, so an abandoned enrolment never turns 2FA off, never breaks
 * the old device and never ends the session. It expires after MAX_AGE_MINUTES.
 *
 * @phpstan-type Pending array{purpose: string, user_id: int, secret: string, started_at: int}
 */
class TwoFactorEnrolment
{
    public const string TURN_ON = 'turn-on';

    public const string NEW_DEVICE = 'new-device';

    public const int MAX_AGE_MINUTES = 15;

    private const string SESSION_KEY = 'two_factor_enrolment';

    /** Starts (or restarts) an enrolment and returns its new secret. */
    public static function start(Session $session, User $user, string $purpose): string
    {
        $secret = app(TwoFactorAuthenticationProvider::class)->generateSecretKey(
            (int) config('fortify-options.two-factor-authentication.secret-length', 16),
        );

        $session->put(self::SESSION_KEY, encrypt([
            'purpose' => $purpose,
            'user_id' => $user->getKey(),
            'secret' => $secret,
            'started_at' => now()->getTimestamp(),
        ]));

        return $secret;
    }

    /** The waiting secret of this user's fresh enrolment for the purpose, or null. */
    public static function secret(Session $session, User $user, string $purpose): ?string
    {
        $stored = $session->get(self::SESSION_KEY);

        if (! is_string($stored)) {
            return null;
        }

        /** @var Pending $pending */
        $pending = decrypt($stored);

        $isFresh = $pending['started_at'] >= now()->subMinutes(self::MAX_AGE_MINUTES)->getTimestamp();

        return $pending['user_id'] === $user->getKey() && $pending['purpose'] === $purpose && $isFresh
            ? $pending['secret']
            : null;
    }

    public static function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }

    /** The secret grouped in fours, as authenticator apps show it. */
    public static function displaySecret(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    /** The QR code for an authenticator app, drawn the way Fortify draws it. */
    public static function qrCodeSvg(User $user, string $secret): string
    {
        $url = app(TwoFactorAuthenticationProvider::class)->qrCodeUrl(
            (string) config('app.name'),
            (string) $user->email,
            $secret,
        );

        $svg = (new Writer(new ImageRenderer(
            new RendererStyle(192, 0, null, null, Fill::uniformColor(new Rgb(255, 255, 255), new Rgb(45, 55, 72))),
            new SvgImageBackEnd,
        )))->writeString($url);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }
}
