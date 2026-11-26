import type { GenerationRequest } from '@/types';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * Starting a generation (HLD B2.1, C5–C6, D-014).
 *
 * Stage D: `start` posts to `POST /generations` (credit reserved, job queued)
 * and the page then follows the stream; A5 builds the shared generation engine
 * used by both the dashboard's Quick Generate and the Generate page.
 */
export type GenerationActions = {
    start(request: GenerationRequest): Promise<ActionResult>;
};

const notConnectedActions: GenerationActions = {
    start: async () => notConnected,
};

let implementation: GenerationActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap may register a mock (D-014). */
export function registerGenerationActions(actions: GenerationActions): void {
    implementation = actions;
}

export function useGenerationActions(): GenerationActions {
    return {
        start: (request) => implementation.start(request),
    };
}
