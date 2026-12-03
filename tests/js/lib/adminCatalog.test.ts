import { describe, expect, it } from 'vitest';
import {
    matchesFilter,
    moveItem,
    parsePriceCents,
    priceInput,
    renumber,
    upsertRow,
    validateCategory,
    validatePackage,
    validateTemplate,
    validateTone,
} from '@/lib/adminCatalog';

const template = {
    name: 'Facebook Post',
    category_id: 1,
    description: 'Hook and body.',
    icon: 'MessageSquare',
    system_prompt: 'Write one post.',
    is_active: true,
    sort_order: '1',
};
const options = {
    takenNames: [{ name: 'facebook post', category_id: 1 }],
    categoryName: 'Social Media',
    descriptionMax: 200,
    promptMax: 20000,
};

describe('template and category rules (B5.1)', () => {
    it('keeps names unique within a category', () => {
        expect(validateTemplate(template, options).name).toBe(
            'A template named "Facebook Post" already exists in Social Media.',
        );
        expect(
            validateTemplate({ ...template, category_id: 2 }, options),
        ).toEqual({});
    });

    it('requires a category and a prompt within the limit', () => {
        const errors = validateTemplate(
            {
                ...template,
                category_id: null,
                system_prompt: 'x'.repeat(20001),
            },
            options,
        );

        expect(errors.category_id).toBeDefined();
        expect(errors.system_prompt).toBe('Keep it within 20,000 characters.');
    });

    it('refuses a duplicate category name', () => {
        expect(
            validateCategory(
                { name: ' blog ', sort_order: '2', is_active: true },
                ['Blog'],
            ).name,
        ).toBeDefined();
    });

    it('requires a tone name and style instructions (G-11)', () => {
        const errors = validateTone(
            {
                name: '',
                description: '',
                style_instructions: ' ',
                sample_content: '',
                sort_order: '1',
                is_active: true,
            },
            5000,
        );

        expect(Object.keys(errors).sort()).toEqual([
            'name',
            'style_instructions',
        ]);
    });
});

describe('package money (integer cents)', () => {
    it('parses prices without floating point', () => {
        expect(parsePriceCents('9.99')).toBe(999);
        expect(parsePriceCents('19.9')).toBe(1990);
        expect(parsePriceCents('5')).toBe(500);

        for (const input of ['0', '', '-1', '1.999', '$5']) {
            expect(parsePriceCents(input)).toBeNull();
        }

        expect(priceInput(405)).toBe('4.05');
    });

    it('requires whole credits above zero', () => {
        const errors = validatePackage({
            name: 'A',
            credits: '0',
            price: '1.00',
            sort_order: '1',
            is_highlighted: false,
            is_active: true,
        });

        expect(Object.keys(errors)).toEqual(['credits']);
    });
});

describe('list changes', () => {
    const rows = [
        { id: 1, sort_order: 1, is_highlighted: true },
        { id: 2, sort_order: 2, is_highlighted: false },
    ];

    it('moves and renumbers', () => {
        expect(renumber(moveItem(rows, 1, 0)).map((r) => r.id)).toEqual([2, 1]);
        expect(renumber(moveItem(rows, 1, 0))[0].sort_order).toBe(1);
        expect(moveItem(rows, 0, 5)).toBe(rows);
    });

    it('allows only one highlighted row', () => {
        const next = upsertRow(rows, {
            id: 2,
            sort_order: 2,
            is_highlighted: true,
        });

        expect(next.filter((r) => r.is_highlighted).map((r) => r.id)).toEqual([
            2,
        ]);
    });

    it('filters by name and status', () => {
        const row = { name: 'Casual', is_active: false };

        expect(matchesFilter(row, 'cas', 'inactive')).toBe(true);
        expect(matchesFilter(row, '', 'active')).toBe(false);
    });
});
