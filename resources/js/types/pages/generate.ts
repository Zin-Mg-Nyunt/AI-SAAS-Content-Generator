import type { TemplateCategory } from '../catalog';
import type { ContentDetail, OutputOwner } from '../generation';
import type { QuickGenerateOptions } from './dashboard';

/** Category chips in the template browser (active categories with active templates). */
export type CategoryChip = Pick<TemplateCategory, 'id' | 'name' | 'slug'>;

/** Props for `user/Generate` (HLD A6 U2, C6). */
export type GeneratePageProps = {
    categories: CategoryChip[];
    /** Templates, tones, cost and prompt limit (shared with Quick Generate). */
    options: QuickGenerateOptions;
    /** Template chosen from a link (`?template=` slug), if any. */
    selectedTemplateId: number | null;
    /**
     * The user's newest generation (HLD C6.3, D-024/D-028): an active one is
     * resumed (never a new request); a Completed one is shown from
     * `ownerContent`; Failed, Incomplete, Cancelled or Expired leave the panel
     * empty (D-025).
     */
    outputOwner: OutputOwner | null;
    /** The owner's saved content when it is Completed and still exists. */
    ownerContent: ContentDetail | null;
};
