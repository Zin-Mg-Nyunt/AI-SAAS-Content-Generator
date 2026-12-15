/**
 * Catalog contracts (HLD C2: template_categories, templates, system_tones, custom_tones).
 * A template's system prompt is never sent to users; only the admin types include it.
 */

export type OutputLanguage = 'en' | 'my';

export type ToneType = 'system' | 'custom';

export type TemplateCategory = {
    id: number;
    name: string;
    slug: string;
    is_active: boolean;
    sort_order: number;
    templates_count?: number;
};

/** Public/user view of a template: no system prompt. */
export type TemplateSummary = {
    id: number;
    slug: string;
    name: string;
    description: string;
    /** Lucide icon name, e.g. "Newspaper". */
    icon: string;
    category_id: number;
    category_name: string;
};

export type OutputLength = 'short' | 'medium' | 'long';

/** One output length a template offers (D-071), e.g. "600–800 words". */
export type LengthChoice = { value: OutputLength; amount: string };

/** A template on the generate forms. */
export type GenerateTemplate = TemplateSummary & { lengths: LengthChoice[] };

/** Admin view (Template Management). */
export type AdminTemplate = TemplateSummary & {
    system_prompt: string;
    is_active: boolean;
    sort_order: number;
    updated_at: string;
    updated_by: string;
    /** Generations in the last 30 days. */
    used_30d: number;
};

/** What users see in tone pickers and the My Tones page. */
export type SystemToneSummary = {
    id: number;
    name: string;
    description: string | null;
};

/** Admin view (Tone Management, HLD G-11). */
export type AdminSystemTone = SystemToneSummary & {
    style_instructions: string;
    sample_content: string | null;
    is_active: boolean;
    sort_order: number;
    updated_at: string;
};

/** A user's own tone (max 20 per user). Never visible to admins. */
export type CustomTone = {
    id: number;
    name: string;
    description: string | null;
    sample_content: string;
    updated_at: string;
};
