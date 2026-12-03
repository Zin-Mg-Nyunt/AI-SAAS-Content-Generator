import type { AdminProviderActions } from '@/composables/actions/adminProviders';

const done = (message: string) => ({ ok: true as const, message });

/** Preview-only mock (D-014): nothing is stored and no provider is called. */
export const mockAdminProviderActions: AdminProviderActions = {
    saveProvider: async () => done('Provider saved.'),
    saveModel: async () => done('Model saved.'),
    setEnabled: async (kind, _id, enabled) =>
        done(
            `${kind === 'provider' ? 'Provider' : 'Model'} ${enabled ? 'enabled' : 'disabled'}.`,
        ),
    setActiveModel: async () => done('Active generation model changed.'),
    testConnection: async () => ({
        ...done('Connection OK · replied in 842 ms (preview).'),
        latency_ms: 842,
    }),
};
