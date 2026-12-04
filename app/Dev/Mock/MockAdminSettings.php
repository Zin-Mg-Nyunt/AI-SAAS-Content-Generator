<?php

namespace App\Dev\Mock;

use Illuminate\Http\Request;

/**
 * Props for the Admin Settings preview (shape: AdminSettingsPageProps in
 * resources/js/types/pages/adminSettings.ts). SMTP server
 * settings are not part of the page (D-037). Tabs use ?tab= in the preview. Preview-only.
 */
final class MockAdminSettings
{
    public const array STATES = ['default', 'unconfigured'];

    public const array TABS = ['general', 'registration', 'credits', 'email', 'maintenance'];

    /**
     * @return array<string, mixed>
     */
    public static function props(Request $request, bool $maintenance): array
    {
        $tab = (string) $request->query('tab', 'general');
        $settings = MockSettings::admin($maintenance);

        // Fresh install: no sender, support email or social links yet.
        if ($request->query('state') === 'unconfigured') {
            $settings['general']['support_email'] = null;
            $settings['general']['social_links'] = [];
            $settings['email'] = ['from_name' => '', 'from_address' => ''];
        }

        // An empty PHP array would reach the page as a list, not an object.
        $settings['general']['social_links'] = (object) $settings['general']['social_links'];

        return [
            'tab' => in_array($tab, self::TABS, true) ? $tab : 'general',
            'settings' => $settings,
            'test_recipient' => MockPersonas::user('admin')['email'],
        ];
    }
}
