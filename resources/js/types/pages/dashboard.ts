import type {
    CustomTone,
    SystemToneSummary,
    TemplateSummary,
} from '../catalog';
import type { ActiveGeneration, ContentSummary } from '../generation';

/** Numbers come from the server; the browser never computes credits (HLD A6 U1). */
export type DashboardStats = {
    /** Balance minus reserved. */
    available_credits: number;
    /** Credits held for a running generation (0 or the generation cost). */
    reserved_credits: number;
    /** Completed generations, all time. */
    total_generations: number;
    credits_used_this_month: number;
    /** e.g. "November 2026". */
    month_label: string;
};

/** What Quick Generate needs (shared with the Generate page in A5). */
export type QuickGenerateOptions = {
    templates: TemplateSummary[];
    systemTones: SystemToneSummary[];
    customTones: Pick<CustomTone, 'id' | 'name'>[];
    /** Current generation cost in credits (Settings → Credits, default 1). */
    generationCost: number;
    /** Prompt limit in characters (HLD Part E starting value 2,000). */
    promptMaxLength: number;
};

/** Props for `user/Dashboard`: served by DashboardController in Stage D. */
export type DashboardPageProps = {
    stats: DashboardStats;
    /** The last 5 completed items, newest first. */
    recentContent: ContentSummary[];
    quickGenerate: QuickGenerateOptions;
    /** A queued or running generation the page can resume (HLD C6). */
    activeGeneration: ActiveGeneration | null;
};

/** One-time result of following the verification link (HLD B1.1), sent as flash data. */
export type VerificationFlash = 'bonus-granted' | 'bonus-unavailable';
