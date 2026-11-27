import type { TemplateCategory } from '../catalog';
import type { ActiveGeneration, ContentDetail } from '../generation';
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
    /** A queued or running generation the page resumes; never a new request (HLD U2). */
    activeGeneration: ActiveGeneration | null;
    /** The latest Completed generation, shown when the user comes back to it. */
    lastCompleted: ContentDetail | null;
    /** The last generation ended Incomplete or Failed while the user was away: info toast only (G-33.2). */
    lastDidNotComplete: boolean;
};
