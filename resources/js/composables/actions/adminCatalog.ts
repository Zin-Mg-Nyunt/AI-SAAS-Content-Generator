import type { CategoryFields, PackageData } from '@/lib/adminCatalog';
import type { TemplateFields, ToneAdminFields } from '@/lib/adminCatalog';
import type { ActionResult } from './types';
import { notConnected } from './types';

export type CatalogKind = 'template' | 'category' | 'tone' | 'package';

/**
 * Admin catalog actions (HLD A7, B5.1–B5.2; D-014). `id` null creates.
 *
 * Stage D (admin + 2FA only, each change audited, catalog and tone caches
 * cleared): resource routes under `/admin/templates`, `/admin/categories`,
 * `/admin/tones` and `/admin/packages`; `reorder` saves the whole order in one
 * request. The server re-validates everything.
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

const notConnectedActions: AdminCatalogActions = {
    saveTemplate: async () => notConnected,
    saveCategory: async () => notConnected,
    saveTone: async () => notConnected,
    savePackage: async () => notConnected,
    setActive: async () => notConnected,
    reorder: async () => notConnected,
    remove: async () => notConnected,
};

let implementation: AdminCatalogActions = notConnectedActions;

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
