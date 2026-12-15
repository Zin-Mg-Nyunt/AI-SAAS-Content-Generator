<?php

namespace App\Dev\Mock;

use App\Notifications\MailBranding;

/** Email branding for the preview: the mock General settings, no database read. Preview-only. */
final class MockMailBranding extends MailBranding
{
    protected function read(): array
    {
        $general = MockSettings::general();

        return [
            'site_name' => $general['site_name'],
            'logo_url' => $general['logo_url'],
            'support_email' => $general['support_email'],
        ];
    }
}
