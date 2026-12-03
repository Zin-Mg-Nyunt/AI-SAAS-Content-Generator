/**
 * Admin Templates, Tones and Credit Packages helpers (HLD A7, B5.1–B5.2,
 * G-11). The server re-checks every rule in Stage D.
 */

export type FieldErrors<T> = Partial<Record<keyof T, string>>;

export type TemplateFields = {
    name: string;
    category_id: number | null;
    description: string;
    icon: string;
    system_prompt: string;
    is_active: boolean;
    sort_order: string;
};

export type CategoryFields = {
    name: string;
    sort_order: string;
    is_active: boolean;
};

export type ToneAdminFields = {
    name: string;
    description: string;
    style_instructions: string;
    sample_content: string;
    sort_order: string;
    is_active: boolean;
};

export type PackageFields = {
    name: string;
    credits: string;
    price: string;
    sort_order: string;
    is_highlighted: boolean;
    is_active: boolean;
};

/** What is saved for a package: money in integer cents. */
export type PackageData = {
    name: string;
    credits: number;
    price_cents: number;
    sort_order: number;
    is_highlighted: boolean;
    is_active: boolean;
};

const wholeNumber = (text: string) => /^\d+$/.test(text.trim());
const sortError = (text: string) =>
    wholeNumber(text) ? undefined : 'Enter a whole number.';
const sameName = (a: string, b: string) =>
    a.trim().toLowerCase() === b.trim().toLowerCase();

function clean<T>(errors: FieldErrors<T>): FieldErrors<T> {
    return Object.fromEntries(
        Object.entries(errors).filter(([, message]) => message !== undefined),
    ) as FieldErrors<T>;
}

export function validateTemplate(
    fields: TemplateFields,
    options: {
        takenNames: { name: string; category_id: number }[];
        categoryName: string;
        descriptionMax: number;
        promptMax: number;
    },
): FieldErrors<TemplateFields> {
    const duplicate = options.takenNames.some(
        (taken) =>
            taken.category_id === fields.category_id &&
            sameName(taken.name, fields.name),
    );

    return clean<TemplateFields>({
        name:
            fields.name.trim() === ''
                ? 'Enter a name.'
                : duplicate
                  ? `A template named "${fields.name.trim()}" already exists in ${options.categoryName}.`
                  : undefined,
        category_id:
            fields.category_id === null ? 'Choose a category.' : undefined,
        description:
            fields.description.trim() === ''
                ? 'Enter a description.'
                : fields.description.length > options.descriptionMax
                  ? `Keep it within ${options.descriptionMax} characters.`
                  : undefined,
        system_prompt:
            fields.system_prompt.trim() === ''
                ? 'Enter the system prompt.'
                : fields.system_prompt.length > options.promptMax
                  ? `Keep it within ${options.promptMax.toLocaleString('en-US')} characters.`
                  : undefined,
        sort_order: sortError(fields.sort_order),
    });
}

export function validateCategory(
    fields: CategoryFields,
    takenNames: string[],
): FieldErrors<CategoryFields> {
    return clean<CategoryFields>({
        name:
            fields.name.trim() === ''
                ? 'Enter a name.'
                : takenNames.some((name) => sameName(name, fields.name))
                  ? 'A category with this name already exists.'
                  : undefined,
        sort_order: sortError(fields.sort_order),
    });
}

/** Name and Style Instructions are required (G-11). */
export function validateTone(
    fields: ToneAdminFields,
    styleMax: number,
): FieldErrors<ToneAdminFields> {
    return clean<ToneAdminFields>({
        name: fields.name.trim() === '' ? 'Enter a name.' : undefined,
        style_instructions:
            fields.style_instructions.trim() === ''
                ? 'Enter the style instructions.'
                : fields.style_instructions.length > styleMax
                  ? `Keep it within ${styleMax.toLocaleString('en-US')} characters.`
                  : undefined,
        sort_order: sortError(fields.sort_order),
    });
}

/** "9.99" → 999, without floating point; null when not a price above zero. */
export function parsePriceCents(text: string): number | null {
    const match = /^(\d{1,7})(?:\.(\d{1,2}))?$/.exec(text.trim());

    if (!match) {
        return null;
    }

    const cents =
        Number(match[1]) * 100 + Number((match[2] ?? '').padEnd(2, '0'));

    return cents > 0 ? cents : null;
}

/** 999 → "9.99" (for the price input). */
export function priceInput(cents: number): string {
    return `${Math.floor(cents / 100)}.${String(cents % 100).padStart(2, '0')}`;
}

export function validatePackage(
    fields: PackageFields,
): FieldErrors<PackageFields> {
    return clean<PackageFields>({
        name: fields.name.trim() === '' ? 'Enter a name.' : undefined,
        credits:
            wholeNumber(fields.credits) && Number(fields.credits) > 0
                ? undefined
                : 'Enter a whole number above zero.',
        price:
            parsePriceCents(fields.price) === null
                ? 'Enter a price such as 9.99.'
                : undefined,
        sort_order: sortError(fields.sort_order),
    });
}

/** Moves the item at `from` to `to`; out-of-range moves change nothing. */
export function moveItem<T>(items: T[], from: number, to: number): T[] {
    if (
        from === to ||
        from < 0 ||
        to < 0 ||
        from >= items.length ||
        to >= items.length
    ) {
        return items;
    }

    const next = [...items];
    const [moved] = next.splice(from, 1);
    next.splice(to, 0, moved);

    return next;
}

/** Sort numbers follow the list order: 1, 2, 3… */
export function renumber<T extends { sort_order: number }>(items: T[]): T[] {
    return items.map((item, index) => ({ ...item, sort_order: index + 1 }));
}

type Row = { id: number; sort_order: number; is_highlighted?: boolean };

/**
 * Adds or replaces a saved row, keeping sort order. A highlighted package
 * takes the highlight from every other one (only one can be highlighted).
 */
export function upsertRow<T extends Row>(items: T[], row: T): T[] {
    const others = items
        .filter((item) => item.id !== row.id)
        .map((item) =>
            row.is_highlighted ? { ...item, is_highlighted: false } : item,
        );

    return [...others, row].sort((a, b) => a.sort_order - b.sort_order);
}

export type ActiveFilter = 'all' | 'active' | 'inactive';

export const ACTIVE_FILTERS: { value: ActiveFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'inactive', label: 'Inactive' },
];

export function matchesFilter(
    item: { name: string; is_active: boolean },
    search: string,
    status: ActiveFilter,
): boolean {
    return (
        item.name.toLowerCase().includes(search.trim().toLowerCase()) &&
        (status === 'all' || item.is_active === (status === 'active'))
    );
}

/** "20 Nov" for the Updated column. */
export function shortDay(iso: string): string {
    return new Intl.DateTimeFormat('en-GB', {
        day: 'numeric',
        month: 'short',
        timeZone: 'UTC',
    }).format(new Date(iso));
}
