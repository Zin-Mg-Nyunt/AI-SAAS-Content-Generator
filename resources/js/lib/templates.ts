import type { TemplateSummary } from '@/types';

/**
 * Templates matching the search text (name, description or category, case-
 * insensitive) and the chosen category chip (null = All).
 */
export function filterTemplates(
    templates: TemplateSummary[],
    query: string,
    categoryId: number | null,
): TemplateSummary[] {
    const needle = query.trim().toLowerCase();

    return templates.filter(
        (template) =>
            (categoryId === null || template.category_id === categoryId) &&
            (needle === '' ||
                [
                    template.name,
                    template.description,
                    template.category_name,
                ].some((text) => text.toLowerCase().includes(needle))),
    );
}

/** Groups templates by category, keeping the order in which categories first appear. */
export function groupByCategory(
    templates: TemplateSummary[],
): { category: string; templates: TemplateSummary[] }[] {
    const groups = new Map<string, TemplateSummary[]>();

    for (const template of templates) {
        groups.set(template.category_name, [
            ...(groups.get(template.category_name) ?? []),
            template,
        ]);
    }

    return [...groups.entries()].map(([category, items]) => ({
        category,
        templates: items,
    }));
}
