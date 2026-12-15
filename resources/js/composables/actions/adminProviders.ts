import { router } from '@inertiajs/vue3';
import {
    activateModel,
    setModelEnabled,
    setProviderEnabled,
    storeModel,
    storeProvider,
    test,
    updateModel,
    updateProvider,
} from '@/actions/App/Http/Controllers/Admin/ProviderController';
import type { ModelFields, ProviderFields } from '@/lib/adminOps';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import type { ActionResult } from './types';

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

/** Runs one save: the server's message on success, its message and field errors otherwise. */
async function run(
    answer: Awaited<ReturnType<typeof sendJson>>,
    fallback: string,
): Promise<ActionResult> {
    if (isOk(answer)) {
        // The page shows what the server stored (the masked key hint included).
        router.reload();

        return { ok: true, message: messageOf(answer, fallback) };
    }

    const errors = answer ? fieldErrorsOf(answer) : undefined;

    return {
        ok: false,
        message: messageOf(answer, "Couldn't save. Please try again."),
        // The language boxes are two fields on the form but one list on the server.
        errors:
            errors && 'languages' in errors
                ? { ...errors, en: errors.languages }
                : errors,
    };
}

const serverActions: AdminProviderActions = {
    async saveProvider(id, fields) {
        const body = { ...fields };

        return run(
            id === null
                ? await sendJson('post', storeProvider.url(), body)
                : await sendJson('put', updateProvider.url(id), body),
            'Provider saved.',
        );
    },
    async saveModel(id, fields) {
        const { en, my, ...rest } = fields;
        const body = {
            ...rest,
            languages: [...(en ? ['en'] : []), ...(my ? ['my'] : [])],
        };

        return run(
            id === null
                ? await sendJson('post', storeModel.url(), body)
                : await sendJson('put', updateModel.url(id), body),
            'Model saved.',
        );
    },
    async setEnabled(kind, id, enabled) {
        const url =
            kind === 'provider'
                ? setProviderEnabled.url(id)
                : setModelEnabled.url(id);

        return run(await sendJson('put', url, { enabled }), 'Saved.');
    },
    async setActiveModel(id) {
        return run(
            await sendJson('put', activateModel.url(id)),
            'This model now serves generations.',
        );
    },
    async testConnection(id) {
        const answer = await sendJson('post', test.url(id));

        if (!isOk(answer)) {
            return {
                ok: false,
                message: messageOf(
                    answer,
                    "Couldn't run the test. Please try again.",
                ),
            };
        }

        router.reload({ only: ['providers', 'attempts', 'health'] });

        const latency = answer.data?.latency_ms;
        const message = messageOf(answer, 'Test finished.');
        const latency_ms = typeof latency === 'number' ? latency : undefined;

        return answer.data?.ok === true
            ? { ok: true, message, latency_ms }
            : { ok: false, message, latency_ms };
    },
};

let implementation: AdminProviderActions = serverActions;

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
