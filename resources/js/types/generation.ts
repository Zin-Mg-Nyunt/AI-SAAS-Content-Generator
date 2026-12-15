import type { OutputLanguage, OutputLength, ToneType } from './catalog';

/**
 * Generation and content contracts (HLD B2, C2: generations, contents; C6 stream events).
 * Generation and content ids are ULIDs.
 */

export type GenerationStatus =
    | 'queued'
    | 'processing'
    | 'streaming'
    | 'completed'
    | 'incomplete'
    | 'failed'
    | 'cancelled'
    | 'expired';

/** Snapshot kept on content so history stays readable after deletes. */
export type TemplateSnapshot = {
    name: string;
    icon: string;
    category: string;
    /** False when the template was deleted or deactivated: show "(no longer available)". */
    available: boolean;
};

export type ToneSnapshot = {
    name: string;
    type: ToneType;
    available: boolean;
};

/** Content History list row (owner only). */
export type ContentSummary = {
    id: string;
    title: string;
    template: TemplateSnapshot;
    tone: ToneSnapshot;
    language: OutputLanguage;
    snippet: string;
    created_at: string;
    updated_at: string;
};

/** Content detail / editor (owner only). */
export type ContentDetail = ContentSummary & {
    content_html: string;
};

export type ActiveGenerationStatus = Extract<
    GenerationStatus,
    'queued' | 'processing' | 'streaming'
>;

export type FinalGenerationStatus = Exclude<
    GenerationStatus,
    ActiveGenerationStatus
>;

/**
 * The user's active generation (at most one per user, D-028), as the server
 * reports it: in `generationTracking.active`, in the 202 of `POST /generations`
 * and in a 409 `generation_active` (HLD C6.3).
 */
export type ActiveGeneration = {
    id: string;
    status: ActiveGenerationStatus;
    created_at: string;
};

/** An ended generation whose outcome was never shown (last 24 h, HLD C6.4). No prompt, no text. */
export type GenerationNotice = {
    id: string;
    status: Exclude<FinalGenerationStatus, 'cancelled'>;
    ended_at: string;
    content_id: string | null;
    failure_message: string | null;
};

/** Shared prop on every page for a logged-in user (HLD C6.3). */
export type GenerationTracking = {
    active: ActiveGeneration | null;
    notices: GenerationNotice[];
};

/** The Output Box owner on Generate and Dashboard: the user's newest generation (HLD C6.3). */
export type OutputOwner = {
    id: string;
    status: GenerationStatus;
    created_at: string;
    ended_at: string | null;
    replay_available: boolean;
};

/** Credit result of a cancel, decided by the server (B2.1 step 10, D-028). */
export type GenerationCancelCredit = 'released' | 'charged';

/** `GET /generations/{id}/status` (HLD C6.5): a few bytes, never any text. */
export type GenerationStatusInfo = {
    id: string;
    status: GenerationStatus;
    ended_at: string | null;
    replay_available: boolean;
    content_id: string | null;
    failure_code: GenerationFailureCode | null;
    /** The reason in words, or null when the generation didn't fail. */
    failure_message: string | null;
};

/** Request body for POST /generations (HLD B2.1). */
export type GenerationRequest = {
    template_id: number;
    prompt: string;
    tone_type: ToneType;
    tone_id: number;
    language: OutputLanguage;
    model_id: number;
    output_length: OutputLength;
    client_request_id: string;
};

/** Events delivered over SSE (HLD C6). */
export type GenerationStreamEvent =
    | { type: 'chunk'; seq: number; text: string }
    | { type: 'done'; seq: number; content_id: string; content_html: string }
    | { type: 'incomplete'; seq: number; reason: 'max_tokens' }
    | {
          type: 'error';
          seq: number;
          code: GenerationFailureCode;
          message: string;
      }
    | { type: 'cancelled'; seq: number; credit: GenerationCancelCredit };

export type GenerationFailureCode =
    | 'provider_busy'
    | 'rate_limited'
    | 'daily_quota'
    | 'timeout'
    | 'unreachable'
    | 'provider_error'
    | 'model_unavailable'
    | 'request_rejected'
    | 'too_large'
    | 'stopped'
    | 'blocked'
    | 'empty_output'
    | 'malformed'
    | 'interrupted'
    | 'expired';

/** Admin view of a user's generations: metadata only, never prompt or text (HLD G-9). */
export type AdminGenerationMeta = {
    id: string;
    content_id: string | null;
    template_name: string;
    tone_name: string;
    language: OutputLanguage;
    status: GenerationStatus;
    model_id: string | null;
    input_tokens: number | null;
    output_tokens: number | null;
    error_class: string | null;
    created_at: string;
    completed_at: string | null;
};
