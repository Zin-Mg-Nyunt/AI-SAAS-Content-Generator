import { router } from '@inertiajs/vue3';
import {
    destroy,
    reorder as reorderRoute,
    setActive as setActiveRoute,
    storeCategory,
    storePackage,
    storeTemplate,
    storeTone,
    updateCategory,
    updatePackage,
    updateTemplate,
    updateTone,
} from '@/actions/App/Http/Controllers/Admin/CatalogController';
import type { CategoryFields, PackageData } from '@/lib/adminCatalog';
import type { TemplateFields, ToneAdminFields } from '@/lib/adminCatalog';
import { fieldErrorsOf, isOk, messageOf, sendJson } from '@/lib/http';
import type { HttpAnswer } from '@/lib/http';
import type { ActionResult } from './types';

export type CatalogKind = 'template' | 'category' | 'tone' | 'package';

/**
 * Admin catalog actions (HLD A7, B5.1–B5.2; D-014). `id` null creates.
 *
 * Superadmin only; each change is audited and the landing cache cleared.
 * Create/update: `POST|PUT /admin/{templates|categories|tones|packages}`;
 * `PATCH /admin/{kind}/{id}/active`, `POST /admin/{kind}/reorder` (the whole
 * order in one request), `DELETE /admin/{kind}/{id}`. The server re-validates
 * everything; after a change the page reloads its props so new rows get their
 * real ids.
 */
export type AdminCatalogActions = {
    saveTemplate(
        id: number | null,
        fields: TemplateFields,
    ): Promise<ActionResult>;
    saveCategory(
        id: number | null,
        fields: CategoryFields,
    ): Promise<ActionResult>;
    saveTone(id: number | null, fields: ToneAdminFields): Promise<ActionResult>;
    savePackage(id: number | null, data: PackageData): Promise<ActionResult>;
    setActive(
        kind: CatalogKind,
        id: number,
        active: boolean,
    ): Promise<ActionResult>;
    reorder(kind: CatalogKind, ids: number[]): Promise<ActionResult>;
    remove(kind: CatalogKind, id: number): Promise<ActionResult>;
};

const PATHS: Record<CatalogKind, string> = {
    template: 'templates',
    category: 'categories',
    tone: 'tones',
    package: 'packages',
};

function result(
    answer: HttpAnswer | null,
    success: string,
    failure: string,
): ActionResult {
    if (isOk(answer)) {
        router.reload();

        return { ok: true, message: messageOf(answer, success) };
    }

    const errors = answer === null ? undefined : fieldErrorsOf(answer);

    return {
        ok: false,
        message: errors
            ? (Object.values(errors)[0] ?? failure)
            : messageOf(answer, failure),
        errors,
    };
}

const SAVE_FAILED = "Couldn't save. Please try again.";

const serverActions: AdminCatalogActions = {
    async saveTemplate(id, fields) {
        return result(
            id === null
                ? await sendJson('post', storeTemplate.url(), fields)
                : await sendJson('put', updateTemplate.url(id), fields),
            'Template saved',
            SAVE_FAILED,
        );
    },

    async saveCategory(id, fields) {
        return result(
            id === null
                ? await sendJson('post', storeCategory.url(), fields)
                : await sendJson('put', updateCategory.url(id), fields),
            'Category saved',
            SAVE_FAILED,
        );
    },

    async saveTone(id, fields) {
        return result(
            id === null
                ? await sendJson('post', storeTone.url(), fields)
                : await sendJson('put', updateTone.url(id), fields),
            'Tone saved',
            SAVE_FAILED,
        );
    },

    async savePackage(id, data) {
        return result(
            id === null
                ? await sendJson('post', storePackage.url(), data)
                : await sendJson('put', updatePackage.url(id), data),
            'Package saved',
            SAVE_FAILED,
        );
    },

    async setActive(kind, id, active) {
        return result(
            await sendJson(
                'patch',
                setActiveRoute.url({ kind: PATHS[kind], id }),
                { active },
            ),
            active ? 'Activated' : 'Deactivated',
            "Couldn't change the status. Please try again.",
        );
    },

    async reorder(kind, ids) {
        return result(
            await sendJson('post', reorderRoute.url({ kind: PATHS[kind] }), {
                ids,
            }),
            'Order saved',
            "Couldn't save the order. Please try again.",
        );
    },

    async remove(kind, id) {
        return result(
            await sendJson('delete', destroy.url({ kind: PATHS[kind], id })),
            'Deleted',
            "Couldn't delete. Please try again.",
        );
    },
};

let implementation: AdminCatalogActions = serverActions;

/** Local UI preview only: the dev bootstrap registers a mock (D-014). */
export function registerAdminCatalogActions(
    actions: AdminCatalogActions,
): void {
    implementation = actions;
}

export function useAdminCatalogActions(): AdminCatalogActions {
    return {
        saveTemplate: (id, fields) => implementation.saveTemplate(id, fields),
        saveCategory: (id, fields) => implementation.saveCategory(id, fields),
        saveTone: (id, fields) => implementation.saveTone(id, fields),
        savePackage: (id, data) => implementation.savePackage(id, data),
        setActive: (kind, id, active) =>
            implementation.setActive(kind, id, active),
        reorder: (kind, ids) => implementation.reorder(kind, ids),
        remove: (kind, id) => implementation.remove(kind, id),
    };
}
