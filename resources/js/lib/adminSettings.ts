import { isValidEmail } from '@/lib/validation';
import type { SocialPlatform } from '@/types';

/** Admin Settings checks (HLD A7, C7). The server validates again in Stage D. */

export const DESCRIPTION_MAX = 300;
export const MAINTENANCE_MESSAGE_MAX = 300;

export const SOCIAL_PLATFORMS: { value: SocialPlatform; label: string }[] = [
    { value: 'facebook', label: 'Facebook' },
    { value: 'instagram', label: 'Instagram' },
    { value: 'x', label: 'X' },
    { value: 'linkedin', label: 'LinkedIn' },
    { value: 'youtube', label: 'YouTube' },
    { value: 'tiktok', label: 'TikTok' },
];

type Errors<T> = Partial<Record<keyof T, string>>;

export type GeneralFields = {
    site_name: string;
    description: string;
    support_email: string;
    social: Record<SocialPlatform, string>;
};

export type GeneralErrors = Partial<
    Record<
        'site_name' | 'description' | 'support_email' | SocialPlatform,
        string
    >
>;

export function isHttpsUrl(text: string): boolean {
    if (!/^https:\/\/\S+$/i.test(text)) {
        return false;
    }

    try {
        return new URL(text).hostname.includes('.');
    } catch {
        return false;
    }
}

export function validateGeneral(fields: GeneralFields): GeneralErrors {
    const errors: GeneralErrors = {};

    if (!fields.site_name.trim()) {
        errors.site_name = 'Enter the website name.';
    }

    if (fields.description.length > DESCRIPTION_MAX) {
        errors.description = `Use ${DESCRIPTION_MAX} characters or fewer.`;
    }

    const email = fields.support_email.trim();

    if (email && !isValidEmail(email)) {
        errors.support_email = 'Enter a valid email address.';
    }

    for (const { value, label } of SOCIAL_PLATFORMS) {
        const url = fields.social[value].trim();

        if (url && !isHttpsUrl(url)) {
            errors[value] = `${label}: enter a full URL starting with https://`;
        }
    }

    return errors;
}

export type CreditFields = { signup_bonus: string; generation_cost: string };

const whole = (text: string) => /^\d+$/.test(text.trim());

export function validateCredits(fields: CreditFields): Errors<CreditFields> {
    const errors: Errors<CreditFields> = {};

    if (!whole(fields.signup_bonus)) {
        errors.signup_bonus = 'Enter a whole number, 0 or more.';
    }

    if (!whole(fields.generation_cost) || +fields.generation_cost < 1) {
        errors.generation_cost = 'Enter a whole number, 1 or more.';
    }

    return errors;
}

export type EmailFields = { from_name: string; from_address: string };

export function validateEmailSettings(
    fields: EmailFields,
): Errors<EmailFields> {
    const errors: Errors<EmailFields> = {};

    if (!fields.from_name.trim()) {
        errors.from_name = 'Enter the sender name.';
    }

    if (!isValidEmail(fields.from_address.trim())) {
        errors.from_address = 'Enter a valid email address.';
    }

    return errors;
}

export function maintenanceMessageError(
    message: string,
    enabled: boolean,
): string | undefined {
    if (enabled && !message.trim()) {
        return 'Enter the message users will see.';
    }

    return message.length > MAINTENANCE_MESSAGE_MAX
        ? `Use ${MAINTENANCE_MESSAGE_MAX} characters or fewer.`
        : undefined;
}

export type ImageKind = 'logo' | 'favicon';

/** The server refuses larger files (2 MB, D-064). */
export const IMAGE_MAX_BYTES = 2 * 1024 * 1024;

export const IMAGE_RULES: Record<
    ImageKind,
    { types: string[]; accept: string; minSize: number; hint: string }
> = {
    logo: {
        types: ['image/png', 'image/jpeg', 'image/webp'],
        accept: '.png,.jpg,.jpeg,.webp',
        minSize: 256,
        hint: 'PNG, JPG or WebP, at least 256 px, up to 2 MB.',
    },
    favicon: {
        types: ['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'],
        accept: '.png,.ico',
        minSize: 32,
        hint: 'ICO or PNG, 32×32 or larger, up to 2 MB.',
    },
};

/** Checks the file type, its size in bytes and its pixel size. SVG is refused: it can carry script. */
export function imageError(
    kind: ImageKind,
    type: string,
    size: { width: number; height: number } | null,
    bytes: number = 0,
): string | undefined {
    const rules = IMAGE_RULES[kind];

    if (!rules.types.includes(type)) {
        return `Wrong file type. ${rules.hint}`;
    }

    if (bytes > IMAGE_MAX_BYTES) {
        return `File is too large. ${rules.hint}`;
    }

    if (
        size === null ||
        size.width < rules.minSize ||
        size.height < rules.minSize
    ) {
        return `Image is too small or unreadable. ${rules.hint}`;
    }

    return undefined;
}
