/**
 * Site settings contracts (HLD C2 settings; A7 Settings tabs; A4.3 landing data sources).
 * The SMTP password is never sent back; only whether one is set.
 */

export type SocialPlatform =
    | 'facebook'
    | 'instagram'
    | 'x'
    | 'linkedin'
    | 'youtube'
    | 'tiktok';

export type GeneralSettings = {
    site_name: string;
    description: string;
    logo_url: string | null;
    favicon_url: string | null;
    support_email: string | null;
    /** Empty platforms are omitted and never rendered (HLD G-3). */
    social_links: Partial<Record<SocialPlatform, string>>;
};

/** What public pages receive. */
export type PublicSiteSettings = GeneralSettings & {
    registration_enabled: boolean;
    signup_bonus: number;
    maintenance: MaintenanceSettings;
    /** True while STRIPE_MODE=test: show the demo-payments note. */
    stripe_test_mode: boolean;
};

export type MaintenanceSettings = {
    enabled: boolean;
    message: string;
};

export type EmailSettings = {
    host: string;
    port: number;
    username: string;
    encryption: 'tls' | 'ssl' | 'none';
    from_address: string;
    from_name: string;
    password_set: boolean;
};

/** Admin → Settings (all tabs). */
export type AdminSettings = {
    general: GeneralSettings;
    registration: { enabled: boolean };
    credits: { signup_bonus: number; generation_cost: number };
    email: EmailSettings;
    maintenance: MaintenanceSettings;
};
