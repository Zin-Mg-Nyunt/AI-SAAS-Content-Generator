/**
 * Contact form rules (HLD A4.2 §8, starting values). These give instant feedback in
 * the browser only; the server validates again and owns spam protection (Stage C).
 */

export type ContactFields = {
    name: string;
    email: string;
    subject: string;
    message: string;
};

export type ContactErrors = Partial<Record<keyof ContactFields, string>>;

export const CONTACT_LIMITS = {
    name: { min: 2, max: 100 },
    email: { max: 254 },
    subject: { min: 3, max: 150 },
    message: { min: 10, max: 5000 },
} as const;

const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

function lengthError(
    label: string,
    value: string,
    min: number,
    max: number,
): string | undefined {
    if (value.length === 0) {
        return `${label} is required.`;
    }

    if (value.length < min) {
        return `${label} must be at least ${min} characters.`;
    }

    if (value.length > max) {
        return `${label} must be at most ${max.toLocaleString('en-US')} characters.`;
    }

    return undefined;
}

/** Validates trimmed values; returns an empty object when everything is valid. */
export function validateContact(fields: ContactFields): ContactErrors {
    const name = fields.name.trim();
    const email = fields.email.trim();
    const subject = fields.subject.trim();
    const message = fields.message.trim();
    const errors: ContactErrors = {};

    const nameError = lengthError(
        'Name',
        name,
        CONTACT_LIMITS.name.min,
        CONTACT_LIMITS.name.max,
    );
    const subjectError = lengthError(
        'Subject',
        subject,
        CONTACT_LIMITS.subject.min,
        CONTACT_LIMITS.subject.max,
    );
    const messageError = lengthError(
        'Message',
        message,
        CONTACT_LIMITS.message.min,
        CONTACT_LIMITS.message.max,
    );

    if (nameError) {
        errors.name = nameError;
    }

    if (email.length === 0) {
        errors.email = 'Email is required.';
    } else if (
        email.length > CONTACT_LIMITS.email.max ||
        !EMAIL_PATTERN.test(email)
    ) {
        errors.email = 'Enter a valid email address.';
    }

    if (subjectError) {
        errors.subject = subjectError;
    }

    if (messageError) {
        errors.message = messageError;
    }

    return errors;
}
