import type { ModelFields, ProviderFields } from '@/lib/adminOps';
import type { ActionResult } from './types';
import { notConnected } from './types';

/**
 * AI provider configuration (HLD A7, C4, C7.5; D-014). The API key is only
 * ever sent to the server, never read back.
 *
 * Stage D (admin + 2FA, audited without secrets): resource routes under
 * `/admin/providers` and its models, and `POST /admin/providers/{id}/test`,
 * which makes one tiny real request.
 */
export type AdminProviderActions = {
    saveProvider(
        id: number | null,
        fields: ProviderFields,
    ): Promise<ActionResult>;
    saveModel(id: number | null, fields: ModelFields): Promise<ActionResult>;
    setEnabled(
        kind: 'provider' | 'model',
        id: number,
        enabled: boolean,
    ): Promise<ActionResult>;
    setActiveModel(id: number): Promise<ActionResult>;
    testConnection(id: number): Promise<ActionResult & { latency_ms?: number }>;
};

const notConnectedActions: AdminProviderActions = {
    saveProvider: async () => notConnected,
    saveModel: async () => notConnected,
    setEnabled: async () => notConnected,
    setActiveModel: async () => notConnected,
    testConnection: async () => notConnected,
};

let implementation: AdminProviderActions = notConnectedActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerAdminProviderActions(
    actions: AdminProviderActions,
): void {
    implementation = actions;
}

export function useAdminProviderActions(): AdminProviderActions {
    return {
        saveProvider: (id, fields) => implementation.saveProvider(id, fields),
        saveModel: (id, fields) => implementation.saveModel(id, fields),
        setEnabled: (kind, id, enabled) =>
            implementation.setEnabled(kind, id, enabled),
        setActiveModel: (id) => implementation.setActiveModel(id),
        testConnection: (id) => implementation.testConnection(id),
    };
}
