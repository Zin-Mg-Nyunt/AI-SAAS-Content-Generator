<?php

namespace App\Dev;

/**
 * Decides whether the local-only UI preview (routes/dev.php) is registered (D-012).
 *
 * Two locks: the environment must be "local" AND PREVIEW_UI_ENABLED must be true.
 * Preview-only code: never referenced from production code (see tests/Unit/ArchTest.php).
 */
final class PreviewGate
{
    public static function allows(string $environment, bool $previewEnabled): bool
    {
        return $environment === 'local' && $previewEnabled;
    }

    public static function isOpen(): bool
    {
        return self::allows(
            (string) config('app.env'),
            (bool) config('app.preview_ui_enabled'),
        );
    }
}
