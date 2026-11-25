import type { CreditPackage } from '../billing';
import type { TemplateCategory, TemplateSummary } from '../catalog';
import type { PublicSiteSettings } from '../settings';

/** Props for `public/Landing` (HLD A4.3): served by LandingController in Stage D. */
export type LandingPageProps = {
    settings: PublicSiteSettings;
    /** Active categories with at least one active template, in sort order. */
    categories: Pick<TemplateCategory, 'id' | 'name' | 'slug'>[];
    /** Active templates in active categories, in sort order; no system prompts. */
    templates: TemplateSummary[];
    /** Active credit packages, in sort order. */
    packages: CreditPackage[];
    /** True when loading templates failed; only that section shows a retry. */
    templatesError: boolean;
    /** True when loading packages failed; only that section shows a retry. */
    packagesError: boolean;
};
