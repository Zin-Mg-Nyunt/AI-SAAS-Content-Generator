import type {
    CustomTone,
    GenerateTemplate,
    OutputLanguage,
    SystemToneSummary,
} from '../catalog';
import type { ContentDetail, ContentSummary, OutputOwner } from '../generation';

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

/** One AI model the user can choose (D-069). Never carries limits, usage or health details. */
export type ModelChoice = {
    id: number;
    /** The real model id, e.g. "gemini-3.5-flash-lite". */
    name: string;
    description: string | null;
    languages: OutputLanguage[];
    unavailable: 'cooldown' | 'quota' | null;
};

/** What Quick Generate needs (shared with the Generate page in A5). */
export type QuickGenerateOptions = {
    templates: GenerateTemplate[];
    systemTones: SystemToneSummary[];
    customTones: Pick<CustomTone, 'id' | 'name'>[];
    /** Every model that is switched on and ready (D-070). */
    models: ModelChoice[];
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
    /** Quick Generate's Output Box owner (HLD C6.3), as on the Generate page. */
    outputOwner: OutputOwner | null;
    ownerContent: ContentDetail | null;
};

/** One-time result of following the verification link (HLD B1.1), sent as flash data. */
export type VerificationFlash = 'bonus-granted' | 'bonus-unavailable';
