import type { AdminSettings } from '../settings';

export type AdminSettingsTab =
    | 'general'
    | 'registration'
    | 'credits'
    | 'email'
    | 'maintenance';

/** Admin → Settings (HLD A7 row 9). */
export type AdminSettingsPageProps = {
    tab: AdminSettingsTab;
    settings: AdminSettings;
    /** The signed-in admin's address, prefilled for Send test email. */
    test_recipient: string;
};
