import { describe, expect, it } from 'vitest';
import { filterTemplates, groupByCategory } from '@/lib/templates';
import type { TemplateSummary } from '@/types';

const template = (
    id: number,
    name: string,
    categoryId: number,
    category: string,
    description = '',
): TemplateSummary => ({
    id,
    slug: name.toLowerCase().replace(/\s+/g, '-'),
    name,
    description,
    icon: 'FileText',
    category_id: categoryId,
    category_name: category,
});

const templates = [
    template(
        1,
        'Facebook Post',
        1,
        'Social Media',
        'Hook, body and call to action',
    ),
    template(
        2,
        'Instagram Caption',
        1,
        'Social Media',
        'Short caption with hashtags',
    ),
    template(3, 'Blog Outline', 2, 'Blog', 'Section-by-section outline'),
];

describe('filterTemplates', () => {
    it('returns everything for an empty search and All', () => {
        expect(filterTemplates(templates, '  ', null)).toHaveLength(3);
    });

    it('matches name, description and category, ignoring case', () => {
        expect(
            filterTemplates(templates, 'INSTA', null).map((t) => t.id),
        ).toEqual([2]);
        expect(
            filterTemplates(templates, 'hashtags', null).map((t) => t.id),
        ).toEqual([2]);
        expect(
            filterTemplates(templates, 'blog', null).map((t) => t.id),
        ).toEqual([3]);
    });

    it('filters by category chip and search together', () => {
        expect(filterTemplates(templates, '', 1).map((t) => t.id)).toEqual([
            1, 2,
        ]);
        expect(filterTemplates(templates, 'outline', 1)).toEqual([]);
    });
});

describe('groupByCategory', () => {
    it('keeps the first-seen category order', () => {
        expect(
            groupByCategory(templates).map((group) => [
                group.category,
                group.templates.length,
            ]),
        ).toEqual([
            ['Social Media', 2],
            ['Blog', 1],
        ]);
    });
});
