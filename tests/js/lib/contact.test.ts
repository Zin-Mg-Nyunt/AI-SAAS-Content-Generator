import { describe, expect, it } from 'vitest';
import { validateContact } from '@/lib/contact';

const valid = {
    name: 'Thiri Aung',
    email: 'thiri@example.com',
    subject: 'Agency plan',
    message: 'Do you offer team accounts?',
};

describe('validateContact', () => {
    it('accepts a valid message', () => {
        expect(validateContact(valid)).toEqual({});
    });

    it('requires every field', () => {
        expect(
            validateContact({ name: '', email: '', subject: '', message: '' }),
        ).toEqual({
            name: 'Name is required.',
            email: 'Email is required.',
            subject: 'Subject is required.',
            message: 'Message is required.',
        });
    });

    it('enforces the minimum lengths after trimming', () => {
        expect(
            validateContact({
                ...valid,
                name: ' A ',
                subject: 'Hi',
                message: 'Too short',
            }),
        ).toEqual({
            name: 'Name must be at least 2 characters.',
            subject: 'Subject must be at least 3 characters.',
            message: 'Message must be at least 10 characters.',
        });
    });

    it('enforces the maximum lengths', () => {
        expect(
            validateContact({
                ...valid,
                name: 'a'.repeat(101),
                subject: 'a'.repeat(151),
                message: 'a'.repeat(5001),
            }),
        ).toEqual({
            name: 'Name must be at most 100 characters.',
            subject: 'Subject must be at most 150 characters.',
            message: 'Message must be at most 5,000 characters.',
        });
    });

    it('rejects an invalid or too long email', () => {
        expect(validateContact({ ...valid, email: 'not-an-email' })).toEqual({
            email: 'Enter a valid email address.',
        });
        expect(
            validateContact({ ...valid, email: `${'a'.repeat(250)}@x.co` }),
        ).toEqual({ email: 'Enter a valid email address.' });
    });
});
