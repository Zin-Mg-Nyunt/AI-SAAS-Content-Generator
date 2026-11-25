import type { OutputLanguage, ToneType } from './catalog';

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

/** Active generation handed to Generate/Dashboard so the page can resume it. */
export type ActiveGeneration = {
    id: string;
    status: Extract<GenerationStatus, 'queued' | 'processing' | 'streaming'>;
};

/** Request body for POST /generations (HLD B2.1). */
export type GenerationRequest = {
    template_id: number;
    prompt: string;
    tone_type: ToneType;
    tone_id: number;
    language: OutputLanguage;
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
      };

export type GenerationFailureCode =
    | 'provider_error'
    | 'timeout'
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
